<?php

namespace App\Http\Controllers;

use App\Actions\Access\ImportAttendanceLogs;
use App\Enums\DeviceCommandStatus;
use App\Models\AccessDevice;
use App\Models\AccessIdentity;
use App\Models\DeviceCommand;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Protocole « push » ADMS des pointeuses ZKTeco : la pointeuse appelle le serveur, jamais l'inverse.
 *
 * GET  /iclock/cdata      poignée de main, le serveur renvoie la configuration
 * POST /iclock/cdata      envoi des pointages (table=ATTLOG) et du journal d'opérations
 * GET  /iclock/getrequest la pointeuse demande ses commandes en attente
 * POST /iclock/devicecmd  la pointeuse rend compte de l'exécution des commandes
 *
 * Une pointeuse inconnue est enregistrée inactive : le gérant l'active depuis l'écran Pointeuses.
 */
class ZkAdmsController extends Controller
{
    public function handshake(Request $request): Response
    {
        $device = $this->device($request);
        if ($device === null) {
            return $this->text('OK');
        }

        return $this->text(implode("\n", [
            "GET OPTION FROM: {$device->serial_number}",
            'ATTLOGStamp='.($device->attlog_stamp ?? '0'),
            'OPERLOGStamp=9999',
            'ATTPHOTOStamp=None',
            'ErrorDelay=30',
            'Delay=10',
            'TransTimes=00:00;14:05',
            'TransInterval=1',
            'TransFlag=TransData AttLog',
            'TimeZone=1',
            'Realtime=1',
            'Encrypt=None',
        ]));
    }

    public function receive(Request $request, ImportAttendanceLogs $importAttendanceLogs): Response
    {
        $device = $this->device($request);
        if ($device === null || ! $device->is_active || strtoupper((string) $request->query('table')) !== 'ATTLOG') {
            return $this->text('OK');
        }

        $count = $importAttendanceLogs->handle($device, $request->getContent());
        if ($request->filled('Stamp')) {
            $device->update(['attlog_stamp' => (string) $request->query('Stamp')]);
        }

        return $this->text("OK: {$count}");
    }

    public function commands(Request $request): Response
    {
        $device = $this->device($request);
        if ($device === null || ! $device->is_active) {
            return $this->text('OK');
        }

        $commands = $device->commands()->where('status', DeviceCommandStatus::Pending)->orderBy('id')->limit(20)->get();
        if ($commands->isEmpty()) {
            return $this->text('OK');
        }

        DeviceCommand::query()->whereKey($commands->modelKeys())->update(['status' => DeviceCommandStatus::Sent, 'sent_at' => now()]);

        return $this->text($commands->map(fn (DeviceCommand $command): string => "C:{$command->id}:{$command->command}")->implode("\n"));
    }

    public function results(Request $request): Response
    {
        $device = $this->device($request);
        if ($device === null) {
            return $this->text('OK');
        }

        foreach (preg_split('/\r\n|\r|\n/', trim($request->getContent())) as $line) {
            parse_str(trim($line), $result);
            $command = isset($result['ID']) ? $device->commands()->find((int) $result['ID']) : null;
            if ($command === null) {
                continue;
            }

            $returnCode = (string) ($result['Return'] ?? '');
            $succeeded = $returnCode !== '' && (int) $returnCode >= 0;
            $command->update([
                'status' => $succeeded ? DeviceCommandStatus::Done : DeviceCommandStatus::Failed,
                'return_code' => $returnCode,
                'completed_at' => now(),
            ]);

            if ($succeeded && ($pin = $command->targetPin()) !== null) {
                AccessIdentity::query()->where('pin', $pin)->update(['synced_at' => now()]);
            }
        }

        return $this->text('OK');
    }

    /**
     * Pointeuse identifiée par son numéro de série (SN) ; enregistrée inactive si elle est inconnue.
     */
    private function device(Request $request): ?AccessDevice
    {
        $serialNumber = trim((string) $request->query('SN'));
        if ($serialNumber === '' || strlen($serialNumber) > 50) {
            return null;
        }

        $device = AccessDevice::query()->firstOrCreate(
            ['serial_number' => $serialNumber],
            ['name' => "Nouvelle pointeuse {$serialNumber}", 'is_active' => false],
        );
        $device->update(['last_seen_at' => now(), 'ip_address' => $request->ip()]);

        return $device;
    }

    private function text(string $body): Response
    {
        return response($body, 200, ['Content-Type' => 'text/plain']);
    }
}
