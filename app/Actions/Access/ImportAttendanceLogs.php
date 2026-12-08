<?php

namespace App\Actions\Access;

use App\Enums\AccessDirection;
use App\Models\AccessDevice;
use App\Models\AccessIdentity;
use App\Models\AccessLog;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Enregistre les pointages envoyés par une pointeuse (table ATTLOG du protocole ADMS ZKTeco).
 *
 * Une ligne = « PIN \t AAAA-MM-JJ HH:MM:SS \t état \t mode de vérification \t … ». Les doublons sont ignorés.
 */
class ImportAttendanceLogs
{
    /**
     * @return int nombre de lignes reçues (la pointeuse attend ce nombre en accusé de réception)
     */
    public function handle(AccessDevice $device, string $body): int
    {
        $lines = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $body)), fn (string $line): bool => $line !== ''));
        $identities = AccessIdentity::query()
            ->whereIn('pin', array_map(fn (string $line): string => trim(explode("\t", $line)[0]), $lines))
            ->get()
            ->keyBy('pin');

        foreach ($lines as $line) {
            $fields = array_map('trim', explode("\t", $line));
            $pin = $fields[0] ?? '';

            try {
                $occurredAt = Carbon::createFromFormat('Y-m-d H:i:s', $fields[1] ?? '');
            } catch (Throwable) {
                continue;
            }
            if ($pin === '' || $occurredAt === null) {
                continue;
            }

            $identity = $identities->get($pin);

            AccessLog::query()->firstOrCreate(
                ['access_device_id' => $device->id, 'pin' => $pin, 'occurred_at' => $occurredAt],
                [
                    'holder_type' => $identity?->holder_type,
                    'holder_id' => $identity?->holder_id,
                    'direction' => $device->direction ?? self::direction($fields[2] ?? null),
                    'verify_mode' => self::verifyMode($fields[3] ?? null),
                    'granted' => true,
                    'source' => 'device',
                ],
            );
        }

        return count($lines);
    }

    /**
     * États ZKTeco : 0 entrée, 1 sortie, 2 pause (sortie), 3 retour de pause, 4 entrée heures sup., 5 sortie heures sup.
     */
    public static function direction(?string $state): AccessDirection
    {
        return match ($state) {
            '0', '3', '4' => AccessDirection::In,
            '1', '2', '5' => AccessDirection::Out,
            default => AccessDirection::Unknown,
        };
    }

    public static function verifyMode(?string $code): ?string
    {
        return match ($code) {
            null, '' => null,
            '0', '3' => 'Code',
            '1' => 'Empreinte',
            '2', '4' => 'Badge',
            '15' => 'Visage',
            default => "Autre ({$code})",
        };
    }
}
