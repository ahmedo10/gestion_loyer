<?php

namespace App\Http\Controllers;

use App\Actions\Access\ImportAttendanceLogs;
use App\Actions\Access\ResolveAccessStatus;
use App\Enums\AccessDirection;
use App\Enums\DevicePurpose;
use App\Models\AccessDevice;
use App\Models\AccessIdentity;
use App\Models\AccessLog;
use App\Models\Student;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Point d'entrée API pour la passerelle / agent local Smart PSS Access.
 *
 * GET  /smartpss/sync  Récupère les droits d'accès à appliquer dans Smart PSS (blocages pour impayés, autorisations)
 * POST /smartpss/ack   Confirme l'application des modifications dans la base locale Smart PSS
 * POST /smartpss/logs  (Optionnel) Reçoit les pointages / passages lus dans Smart PSS
 */
class SmartPssController extends Controller
{
    /**
     * Récupère la liste des résidents à synchroniser dans Smart PSS.
     */
    public function sync(Request $request, ResolveAccessStatus $resolveAccessStatus): JsonResponse
    {
        $device = $this->authenticateAndTouch($request);
        if ($device instanceof JsonResponse) {
            return $device;
        }

        $force = $request->boolean('force') || $request->boolean('all');

        $allAccessDevices = AccessDevice::query()->controllingAccess()->get();

        $students = Student::query()
            ->has('accessIdentity')
            ->with(['accessIdentity', 'activeStay.bed.room.building'])
            ->withAccessFacts()
            ->get();

        $items = [];

        foreach ($students as $student) {
            $identity = $student->relationLoaded('accessIdentity') ? $student->accessIdentity : $student->accessIdentity()->first();
            if ($identity === null) {
                continue;
            }

            $status = $resolveAccessStatus->handle($student);
            $authorized = $status->isAuthorized();

            // Si force = false, on n'envoie que les changements ou ceux qui n'ont jamais été confirmés
            if (! $force && $identity->device_authorized === $authorized && $identity->synced_at !== null) {
                continue;
            }

            // Marque l'identité en attente de synchronisation
            if ($identity->device_authorized !== $authorized) {
                $identity->update([
                    'device_authorized' => $authorized,
                    'synced_at' => null,
                ]);
            }

            $stay = $student->activeStay;
            $room = $stay?->bed?->room;
            $building = $room?->building;

            $allowedDevices = $authorized
                ? $allAccessDevices->filter(fn (AccessDevice $d) => $d->allowsStudent($student))->pluck('serial_number')->values()->all()
                : [];

            $items[] = [
                'pin' => (string) $identity->pin,
                'name' => $student->full_name,
                'card_number' => $identity->card_number,
                'authorized' => $authorized,
                'status' => $status->value,
                'reason' => $status->getLabel(),
                'building' => $building?->name,
                'floor' => $room?->floor,
                'room' => $room?->number,
                'allowed_devices' => $allowedDevices,
            ];
        }

        return response()->json([
            'status' => 'success',
            'server_time' => now()->toIso8601String(),
            'device' => $device->serial_number,
            'count' => count($items),
            'items' => $items,
        ]);
    }

    /**
     * Accusé de réception envoyé par l'agent local après mise à jour dans Smart PSS.
     */
    public function ack(Request $request): JsonResponse
    {
        $device = $this->authenticateAndTouch($request);
        if ($device instanceof JsonResponse) {
            return $device;
        }

        $validated = $request->validate([
            'pins' => ['required', 'array'],
            'pins.*' => ['required', 'string'],
        ]);

        $count = AccessIdentity::query()
            ->whereIn('pin', $validated['pins'])
            ->update(['synced_at' => now()]);

        return response()->json([
            'status' => 'success',
            'acknowledged_count' => $count,
            'synced_at' => now()->toIso8601String(),
        ]);
    }

    /**
     * Rapport de fin de passage de l'agent : résultat et badges lus sur le contrôleur.
     * Seul le dernier est conservé, sur la passerelle (affiché par « Dernier retour » dans Filament).
     */
    public function report(Request $request): JsonResponse
    {
        $device = $this->authenticateAndTouch($request);
        if ($device instanceof JsonResponse) {
            return $device;
        }

        $validated = $request->validate([
            'result' => ['required', 'in:ok,partial,failed,simulation,probe'],
            'message' => ['nullable', 'string', 'max:500'],
            'processed' => ['nullable', 'integer', 'min:0'],
            'applied' => ['nullable', 'integer', 'min:0'],
            'failed' => ['nullable', 'array', 'max:500'],
            'failed.*' => ['string', 'max:20'],
            'cards_total' => ['nullable', 'integer', 'min:0'],
            'cards' => ['nullable', 'array', 'max:10000'],
            'cards.*.card_no' => ['required', 'string', 'max:32'],
            'cards.*.doors' => ['nullable', 'array', 'max:32'],
            'cards.*.doors.*' => ['integer', 'min:1', 'max:32'],
            'cards.*.pin' => ['nullable', 'string', 'max:20'],
            'cards.*.user_id' => ['nullable', 'string', 'max:32'],
        ]);

        $device->update(['last_report' => $validated, 'last_report_at' => now()]);

        return response()->json(['status' => 'success']);
    }

    /**
     * Réception des passages / pointages lus depuis Smart PSS.
     */
    public function logs(Request $request, ImportAttendanceLogs $importAttendanceLogs): JsonResponse
    {
        $device = $this->authenticateAndTouch($request);
        if ($device instanceof JsonResponse) {
            return $device;
        }

        // Support d'un payload brut texte (similaire à ADMS) ou JSON
        if ($request->isJson() && $request->has('logs')) {
            $logs = (array) $request->input('logs', []);
            $pins = array_unique(array_filter(array_column($logs, 'pin')));

            $identities = AccessIdentity::query()
                ->whereIn('pin', $pins)
                ->get()
                ->keyBy('pin');

            // Chaque passage est rattaché à la porte (pointeuse Filament) qui l'a enregistré, sinon à la passerelle
            $doors = AccessDevice::query()
                ->whereIn('serial_number', array_unique(array_filter(array_column($logs, 'device_sn'))))
                ->get()
                ->keyBy('serial_number');

            $imported = 0;
            foreach ($logs as $item) {
                $pin = (string) ($item['pin'] ?? '');
                $time = (string) ($item['occurred_at'] ?? $item['time'] ?? '');

                try {
                    $occurredAt = Carbon::parse($time);
                } catch (\Throwable) {
                    continue;
                }

                if ($pin === '' || $occurredAt === null) {
                    continue;
                }

                $identity = $identities->get($pin);
                $door = $doors->get((string) ($item['device_sn'] ?? '')) ?? $device;
                $direction = match (strtolower((string) ($item['direction'] ?? ''))) {
                    'in', 'entry', '0' => AccessDirection::In,
                    'out', 'exit', '1' => AccessDirection::Out,
                    default => $door->direction ?? AccessDirection::Unknown,
                };

                $log = AccessLog::query()->firstOrCreate(
                    ['access_device_id' => $door->id, 'pin' => $pin, 'occurred_at' => $occurredAt],
                    [
                        'holder_type' => $identity?->holder_type,
                        'holder_id' => $identity?->holder_id,
                        'direction' => $direction,
                        'verify_mode' => (string) ($item['verify_mode'] ?? 'Badge'),
                        'granted' => (bool) ($item['granted'] ?? true),
                        'source' => 'device',
                    ],
                );
                // Les passages déjà reçus (recouvrement entre deux imports) ne sont pas recomptés
                $imported += $log->wasRecentlyCreated ? 1 : 0;
            }

            return response()->json([
                'status' => 'success',
                'imported_count' => $imported,
            ]);
        }

        // Si le corps est du texte brut type ATTLOG
        $count = $importAttendanceLogs->handle($device, $request->getContent());

        return response()->json([
            'status' => 'success',
            'imported_count' => $count,
        ]);
    }

    /**
     * Authentifie l'agent local par jeton Bearer et met à jour l'état de la pointeuse/passerelle.
     */
    private function authenticateAndTouch(Request $request): AccessDevice|JsonResponse
    {
        $configuredToken = (string) config('services.smartpss.token');

        if ($configuredToken !== '') {
            $providedToken = (string) ($request->bearerToken() ?? $request->header('X-API-KEY') ?? $request->query('token'));
            if (! hash_equals($configuredToken, $providedToken)) {
                return response()->json([
                    'error' => 'Non autorisé : jeton API Smart PSS manquant ou invalide.',
                ], Response::HTTP_UNAUTHORIZED);
            }
        }

        $sn = (string) ($request->query('sn') ?? $request->header('X-Device-SN') ?? config('services.smartpss.device_sn', 'SMARTPSS-01'));

        /** @var AccessDevice $device */
        $device = AccessDevice::query()->firstOrCreate(
            ['serial_number' => $sn],
            [
                'name' => 'Passerelle Smart PSS',
                'location' => 'Serveur local',
                'purpose' => DevicePurpose::Both,
                'is_active' => true,
            ]
        );

        $device->update([
            'last_seen_at' => now(),
            'ip_address' => $request->ip(),
        ]);

        return $device;
    }
}
