<?php

namespace App\Actions\Access;

use App\Enums\DeviceCommandStatus;
use App\Models\AccessDevice;
use App\Models\AccessIdentity;
use App\Models\DeviceCommand;
use App\Models\Student;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Envoie aux pointeuses les droits qui ont changé : ajout des résidents autorisés, retrait des autres.
 *
 * Les commandes attendent dans device_commands ; chaque pointeuse les récupère à sa prochaine connexion (ADMS).
 */
class SyncAccessRights
{
    public function __construct(private ResolveAccessStatus $resolveAccessStatus) {}

    /**
     * @param  iterable<Student>|null  $students  null = tous les résidents ayant un ID pointeuse
     * @param  bool  $force  renvoyer même si l'état n'a pas changé (nouvelle pointeuse, resynchronisation)
     * @return int nombre de commandes mises en file
     */
    public function handle(?iterable $students = null, bool $force = false, ?AccessDevice $onlyDevice = null): int
    {
        $devices = $onlyDevice ? collect([$onlyDevice]) : AccessDevice::query()->controllingAccess()->get();

        $students = $students === null
            ? Student::query()->has('accessIdentity')->with('accessIdentity')->with('activeStay.bed.room.building')->withAccessFacts()->get()
            : collect($students);

        $queued = 0;
        foreach ($students as $student) {
            $identity = $student->relationLoaded('accessIdentity') ? $student->accessIdentity : $student->accessIdentity()->first();
            if ($identity === null) {
                continue;
            }

            $authorized = $this->resolveAccessStatus->handle($student)->isAuthorized();
            if (! $force && $identity->device_authorized === $authorized) {
                continue;
            }

            $queued += $this->queue($identity, $authorized, $student, $devices);
        }

        return $queued;
    }

    /**
     * @param  Collection<int, AccessDevice>  $devices
     */
    private function queue(AccessIdentity $identity, bool $authorized, Student $student, Collection $devices): int
    {
        return DB::transaction(function () use ($identity, $authorized, $student, $devices): int {
            foreach ($devices as $device) {
                $deviceAllowed = $authorized && $device->allowsStudent($student);
                $command = $deviceAllowed
                    ? DeviceCommand::userInfo($identity, $student->full_name)
                    : DeviceCommand::deleteUser($identity->pin);

                // Une commande plus récente sur le même ID rend caduques celles qui n'ont pas encore été envoyées
                $device->commands()
                    ->where('status', DeviceCommandStatus::Pending)
                    ->where(fn ($q) => $q->where('command', 'like', "DATA UPDATE USERINFO PIN={$identity->pin}\t%")->orWhere('command', DeviceCommand::deleteUser($identity->pin)))
                    ->delete();

                $device->commands()->create(['command' => $command, 'status' => DeviceCommandStatus::Pending]);
            }

            $identity->update(['device_authorized' => $authorized, 'synced_at' => null]);

            return $devices->count();
        });
    }
}
