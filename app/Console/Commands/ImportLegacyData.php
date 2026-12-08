<?php

namespace App\Console\Commands;

use App\Actions\Housing\SyncRoomBeds;
use App\Enums\Gender;
use App\Enums\StayStatus;
use App\Models\Bed;
use App\Models\Building;
use App\Models\Room;
use App\Models\Stay;
use App\Models\Student;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Reprend les chambres, résidents et réservations de l'ancienne application (connexion « legacy »).
 * Les mots de passe bcrypt sont conservés ; les anciens hachages md5 ne sont pas repris
 * (le résident devra recevoir un nouveau mot de passe).
 */
#[Signature('foyer:import-legacy {--building=Bâtiment principal : Nom du bâtiment qui recevra les chambres}')]
#[Description('Importe les chambres, résidents et réservations de l\'ancienne application')]
class ImportLegacyData extends Command
{
    private Connection $legacy;

    public function handle(SyncRoomBeds $syncRoomBeds): int
    {
        $this->legacy = DB::connection('legacy');

        if (Room::query()->exists() || Student::query()->exists()) {
            $this->error('La base contient déjà des chambres ou des résidents : import annulé pour éviter les doublons.');

            return self::FAILURE;
        }

        $report = DB::transaction(function () use ($syncRoomBeds): array {
            $rooms = $this->importRooms($syncRoomBeds);
            [$students, $withoutPassword] = $this->importStudents();
            $stays = $this->importStays($rooms);

            return compact('rooms', 'students', 'withoutPassword', 'stays');
        });

        $this->components->info('Import terminé.');
        $this->table(['Élément', 'Quantité'], [
            ['Chambres', $report['rooms']->count()],
            ['Lits', Bed::query()->count()],
            ['Résidents', $report['students']],
            ['… sans mot de passe utilisable', $report['withoutPassword']],
            ['Séjours', $report['stays']],
        ]);

        if ($report['withoutPassword'] > 0) {
            $this->components->warn('Les résidents sans mot de passe doivent en recevoir un (fiche résident > Modifier) pour accéder à leur espace.');
        }

        return self::SUCCESS;
    }

    /**
     * @return Collection<string, Room> chambres indexées par ancien numéro
     */
    private function importRooms(SyncRoomBeds $syncRoomBeds): Collection
    {
        $building = Building::create(['name' => $this->option('building')]);

        return $this->legacy->table('rooms')->orderBy('room_no')->get()
            ->mapWithKeys(function (object $legacy) use ($building, $syncRoomBeds): array {
                $room = $building->rooms()->forceCreate([
                    'number' => (string) $legacy->room_no,
                    'capacity' => max(1, (int) $legacy->seater),
                    'monthly_fee' => $legacy->fees,
                    'created_at' => $legacy->posting_date,
                ]);
                $syncRoomBeds->handle($room);

                return [(string) $legacy->room_no => $room];
            });
    }

    /**
     * @return array{0: int, 1: int} [résidents importés, dont sans mot de passe utilisable]
     */
    private function importStudents(): array
    {
        $withoutPassword = 0;

        // Comptes existants : l'identifiant est conservé
        foreach ($this->legacy->table('userregistration')->orderBy('id')->get() as $legacy) {
            $password = $this->reusablePassword($legacy->password);
            $withoutPassword += $password === null ? 1 : 0;

            $student = new Student([
                'reg_no' => $this->clean($legacy->regNo),
                'first_name' => $this->clean(trim($legacy->firstName.' '.$legacy->middleName)) ?? '—',
                'last_name' => $this->clean($legacy->lastName) ?? '—',
                'gender' => $this->gender($legacy->gender),
                'phone' => $this->phone($legacy->contactNo),
                'email' => Str::lower(trim($legacy->email)),
                'password' => $password,
            ]);
            $student->id = $legacy->id;
            $student->created_at = $legacy->regDate;
            $student->save();
        }

        // Personnes présentes seulement dans les réservations, et compléments de profil
        $latestBookings = $this->legacy->table('registration')->orderBy('id')->get()->keyBy(fn (object $row): string => Str::lower(trim($row->emailid)));
        foreach ($latestBookings as $email => $booking) {
            $student = Student::query()->firstOrNew(['email' => $email]);
            if (! $student->exists) {
                $withoutPassword++;
            }
            $student->fill([
                'reg_no' => $student->reg_no ?? $this->clean($booking->regno),
                'first_name' => $student->first_name ?? $this->clean(trim($booking->firstName.' '.$booking->middleName)) ?? '—',
                'last_name' => $student->last_name ?? $this->clean($booking->lastName) ?? '—',
                'gender' => $student->gender ?? $this->gender($booking->gender),
                'phone' => $student->phone ?? $this->phone($booking->contactno),
                'field_of_study' => $this->clean($booking->course),
                'guardian_name' => $this->clean($booking->guardianName),
                'guardian_relation' => $this->clean($booking->guardianRelation),
                'guardian_phone' => $this->phone($booking->guardianContactno),
                'emergency_phone' => $this->phone($booking->egycontactno),
                'address' => $this->clean($booking->corresAddress),
                'city' => $this->clean($booking->corresCIty),
            ])->save();
        }

        return [Student::query()->count(), $withoutPassword];
    }

    /**
     * Chaque réservation devient un séjour ; les lits sont attribués dans l'ordre d'arrivée par chambre.
     *
     * @param  Collection<string, Room>  $rooms
     */
    private function importStays(Collection $rooms): int
    {
        $studentIds = Student::query()->pluck('id', 'email');
        $count = 0;

        $this->legacy->table('registration')->orderBy('id')->get()
            ->groupBy('roomno')
            ->each(function (Collection $bookings, string $roomNo) use ($rooms, $studentIds, &$count): void {
                $room = $rooms->get($roomNo);
                if ($room === null) {
                    $this->components->warn("Chambre {$roomNo} introuvable : {$bookings->count()} réservation(s) ignorée(s).");

                    return;
                }
                $beds = $room->beds()->get()->values();

                foreach ($bookings->values() as $index => $booking) {
                    $start = Carbon::parse($booking->stayfrom);
                    $plannedEnd = $start->copy()->addMonths((int) $booking->duration);
                    $isOver = $plannedEnd->isPast();

                    Stay::forceCreate([
                        'student_id' => $studentIds[Str::lower(trim($booking->emailid))],
                        'bed_id' => $beds[$index % $beds->count()]->id,
                        'status' => $isOver ? StayStatus::Ended : StayStatus::Active,
                        'start_date' => $start,
                        'planned_end_date' => $plannedEnd,
                        'end_date' => $isOver ? $plannedEnd : null,
                        'monthly_fee' => $booking->feespm,
                        'with_meals' => (bool) $booking->foodstatus,
                        'created_at' => $booking->postingDate,
                    ]);
                    $count++;
                }
            });

        return $count;
    }

    /**
     * Les hachages bcrypt fonctionnent tels quels ; md5 ou texte clair ne sont pas repris.
     */
    private function reusablePassword(?string $hash): ?string
    {
        return $hash !== null && Hash::isHashed($hash) && str_starts_with($hash, '$2y$') ? $hash : null;
    }

    private function gender(?string $value): ?Gender
    {
        return match (Str::lower((string) $value)) {
            'male' => Gender::Male,
            'female' => Gender::Female,
            default => null,
        };
    }

    private function phone(int|string|null $value): ?string
    {
        return $this->clean((string) $value) === '0' ? null : $this->clean((string) $value);
    }

    private function clean(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
