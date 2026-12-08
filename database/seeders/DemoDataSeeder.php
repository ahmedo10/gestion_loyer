<?php

namespace Database\Seeders;

use App\Actions\Access\AssignAccessIdentity;
use App\Actions\Access\SuspendAccess;
use App\Actions\Billing\GenerateMonthlyInvoices;
use App\Actions\Billing\RecordPayment;
use App\Actions\Housing\SyncRoomBeds;
use App\Enums\AccessDirection;
use App\Enums\BuildingGender;
use App\Enums\DeviceCommandStatus;
use App\Enums\DevicePurpose;
use App\Enums\ExpenseStatus;
use App\Enums\Gender;
use App\Enums\MaintenanceCategory;
use App\Enums\MaintenancePriority;
use App\Enums\MaintenanceStatus;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Enums\StayStatus;
use App\Models\AccessDevice;
use App\Models\AccessIdentity;
use App\Models\AccessLog;
use App\Models\Bed;
use App\Models\Building;
use App\Models\DeviceCommand;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Invoice;
use App\Models\MaintenanceRequest;
use App\Models\Payment;
use App\Models\Room;
use App\Models\Setting;
use App\Models\Stay;
use App\Models\Student;
use App\Models\User;
use App\Support\Money;
use Database\Factories\TunisianIdentity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * Données de démonstration réalistes, d'après l'ancien logiciel : un foyer privé pour résidentes à Manouba,
 * un seul bloc de deux étages (42 chambres, 79 lits), de septembre 2025 à aujourd'hui.
 *
 * php artisan db:seed --class=DemoDataSeeder — ne fait rien si des paiements existent déjà.
 */
class DemoDataSeeder extends Seeder
{
    private User $manager;

    private User $accountant;

    private User $reception;

    /**
     * @var Collection<int, Student>
     */
    private Collection $students;

    public function run(): void
    {
        if (Payment::query()->exists()) {
            $this->command->warn('Des paiements existent déjà : les données de démonstration ne sont pas ajoutées.');

            return;
        }

        // Script ponctuel : le chargement paresseux des relations reste lisible ici
        Model::preventLazyLoading(false);
        fake()->seed(2026);

        $this->prepareStaffAndSettings();
        $this->prepareBuildings();
        $this->renameExistingStudents();
        $this->createStays();
        $this->createPendingRequests();
        $this->billAndCollect();
        $this->settleDepartedDebts();
        $this->createExpenses();
        $this->createMaintenanceRequests();
        $this->createAccessData();

        $this->command->info(sprintf(
            '%d résidents, %d séjours, %d factures, %d paiements, %d dépenses, %d demandes de maintenance.',
            Student::query()->count(), Stay::query()->count(), Invoice::query()->count(),
            Payment::query()->count(), Expense::query()->count(), MaintenanceRequest::query()->count(),
        ));
    }

    private function prepareStaffAndSettings(): void
    {
        $this->manager = $this->staff('gerant@foyer.test', 'Mohamed Ben Salah', Role::Manager);
        $this->accountant = $this->staff('comptable@foyer.test', 'Leila Trabelsi', Role::Accountant);
        $this->reception = $this->staff('accueil@foyer.test', 'Sami Jaziri', Role::Reception);
        User::query()->where('email', 'admin@foyer.test')->update(['name' => 'Karim Mansouri']);

        Setting::put('foyer_name', 'Atlas Foyer');
        foreach ([
            'foyer_legal_name' => 'STE Atlas Foyer', 'foyer_manager_name' => 'M. Kanane Ouadhane', 'foyer_manager_title' => 'gérant légal',
            'foyer_address' => 'Route de Mateur km 7', 'foyer_postal_code' => '2010', 'foyer_city' => 'Manouba',
            'foyer_phone' => '+216 71 600 000', 'foyer_email' => 'contact@atlasfoyer.tn',
            'site_tagline' => 'Foyer privé pour résidentes à Manouba', 'site_opening_hours' => 'Accueil du lundi au samedi, 8 h – 18 h',
            'site_about' => 'Atlas Foyer accueille les résidentes dans un bâtiment unique de deux étages, sur la route de Mateur, à quelques minutes des facultés de La Manouba.
Chambres individuelles, doubles, triples et quadruples, cuisines et salles de bains communes entretenues chaque jour, accès sécurisé par badge.',
        ] as $name => $value) {
            Setting::put($name, $value);
        }
        Setting::put('currency', 'DT');
        Setting::put('default_deposit', '300');
        Setting::put('invoice_due_day', '5');
        Setting::put('unpaid_block_day', '10');

        Auth::guard('web')->setUser($this->manager);
    }

    private function staff(string $email, string $name, Role $role): User
    {
        return User::query()->updateOrCreate(
            ['email' => $email],
            ['name' => $name, 'role' => $role, 'is_active' => true, 'password' => 'password'],
        );
    }

    /**
     * Chambres du foyer, relevées sur l'ancien logiciel : numéro => [lits, loyer mensuel d'un lit].
     * Préfixe A : 1er étage, préfixe B : 2e étage.
     */
    private const ROOMS = [
        'A101' => [3, 280], 'A102' => [3, 280], 'A103' => [2, 300], 'A104' => [1, 350], 'A105' => [2, 300],
        'A106' => [2, 300], 'A107' => [2, 300], 'A108' => [1, 400], 'A109' => [1, 350], 'A110' => [1, 400],
        'A111' => [2, 300], 'A112' => [2, 300], 'A113' => [4, 220],
        'B101' => [3, 280], 'B102' => [2, 450], 'B103' => [2, 400], 'B104' => [3, 280], 'B105' => [2, 400],
        'B106' => [3, 280], 'B107' => [2, 350], 'B108' => [1, 650], 'B109' => [2, 300], 'B110' => [2, 400],
        'B111' => [2, 400], 'B112' => [2, 300], 'B113' => [4, 300], 'B114' => [2, 300], 'B115' => [1, 400],
        'B116' => [2, 300], 'B117' => [1, 400], 'B118' => [3, 300], 'B119' => [1, 400], 'B120' => [1, 500],
        'B121' => [1, 550], 'B122' => [2, 300], 'B123' => [1, 550], 'B124' => [2, 300], 'B125' => [1, 550],
        'B126' => [2, 300], 'B127' => [1, 550], 'B128' => [1, 400], 'B129' => [1, 400],
    ];

    /**
     * Un seul bloc, réservé aux filles, sur deux étages : 42 chambres, 79 lits.
     * Un bâtiment importé de l'ancienne application est repris et renommé.
     */
    private function prepareBuildings(): void
    {
        $building = Building::query()->where('name', 'Bâtiment principal')->first()
            ?? Building::query()->firstOrNew(['name' => 'Foyer Atlas']);
        $building->fill(['name' => 'Foyer Atlas', 'gender' => BuildingGender::Female, 'notes' => 'Bloc unique, deux étages, réservé aux résidentes'])->save();

        foreach (self::ROOMS as $number => [$capacity, $fee]) {
            $room = Room::query()->updateOrCreate(
                ['building_id' => $building->id, 'number' => $number],
                ['floor' => str_starts_with($number, 'A') ? 1 : 2, 'capacity' => $capacity, 'monthly_fee' => $fee],
            );
            app(SyncRoomBeds::class)->handle($room);
        }
    }

    /**
     * Les résidents importés de l'ancienne application reçoivent une identité tunisienne.
     */
    private function renameExistingStudents(): void
    {
        foreach (Student::query()->orderBy('id')->get() as $index => $student) {
            [$firstName, $lastName, $email] = $index === 0
                ? ['Ikram', 'Dhawadi', 'ikram.dhawadi@gmail.com']
                : [$first = TunisianIdentity::firstName(Gender::Female), $last = TunisianIdentity::lastName(), TunisianIdentity::email($first, $last)];

            $student->update([
                'gender' => Gender::Female,
                'occupation' => 'résidente',
                'first_name' => $firstName,
                'last_name' => $lastName,
                'email' => $email,
                'phone' => TunisianIdentity::phone(),
                'national_id' => TunisianIdentity::cin(),
                'city' => TunisianIdentity::city(),
                'address' => fake()->buildingNumber().', rue '.fake()->randomElement(['Habib Bourguiba', 'de Marseille', 'Ibn Khaldoun', 'de la Liberté', 'Farhat Hached', 'Ali Belhouane']),
                ...TunisianIdentity::studies(),
                'study_year' => fake()->randomElement(['L1', 'L2', 'L3', 'M1', 'M2']),
                'guardian_name' => TunisianIdentity::firstName(Gender::Male).' '.$lastName,
                'guardian_relation' => 'Père',
                'national_id_issued_on' => fake()->dateTimeBetween('-6 years', '-1 year'),
                'national_id_issued_place' => TunisianIdentity::city(),
                'guardian_phone' => TunisianIdentity::phone(),
            ]);
        }

        $this->students = Student::query()->get();
    }

    /**
     * Année 2025-2026 (septembre à juillet, quelques résidentes à l'année), puis rentrée 2026-2027 : le foyer est complet.
     */
    private function createStays(): void
    {
        $beds = Bed::query()->with('room.building', 'activeStay')->where('status', 'active')->get();
        $yearRound = collect();

        foreach ($beds as $bed) {
            if ($bed->activeStay !== null || fake()->boolean(15)) {
                continue;
            }
            $student = $this->freeStudent($bed, '2025-09-01');
            $start = Carbon::parse('2025-09-15')->addDays(fake()->numberBetween(0, 25));

            if (fake()->boolean(12)) {
                $this->stay($student, $bed, $start, null, Carbon::parse('2027-06-30'));
                $yearRound->push($bed->id);

                continue;
            }

            $this->stay($student, $bed, $start, Carbon::parse('2026-06-15')->addDays(fake()->numberBetween(0, 30)));
        }

        foreach ($beds as $bed) {
            if ($bed->activeStay !== null || $yearRound->contains($bed->id)) {
                continue;
            }
            $student = $this->freeStudent($bed, '2026-08-01', preferReturning: fake()->boolean(50));
            $start = Carbon::parse(fake()->boolean(85) ? '2026-09-01' : '2026-09-15');
            $this->stay($student, $bed, $start, null, Carbon::parse('2027-06-30'));
        }
    }

    /**
     * Un résident du bon genre sans séjour depuis la date donnée : un ancien résident si demandé, sinon un nouveau.
     */
    private function freeStudent(Bed $bed, string $since, bool $preferReturning = false): Student
    {
        $gender = $bed->room->building->gender === BuildingGender::Female ? Gender::Female : Gender::Male;

        $candidates = $this->students
            ->where('gender', $gender)
            ->filter(fn (Student $student): bool => $student->stays()
                ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>', $since))
                ->whereIn('status', [StayStatus::Active, StayStatus::Ended, StayStatus::Pending])
                ->doesntExist());

        if ($preferReturning) {
            $returning = $candidates->filter(fn (Student $student): bool => $student->stays()->exists());
            if ($returning->isNotEmpty()) {
                return $returning->random();
            }
        }

        $fresh = $candidates->filter(fn (Student $student): bool => $student->stays()->doesntExist());

        return $fresh->isNotEmpty() ? $fresh->random() : $this->newStudent($gender);
    }

    private function newStudent(Gender $gender): Student
    {
        $firstName = TunisianIdentity::firstName($gender);
        $lastName = TunisianIdentity::lastName();

        $student = Student::factory()->create([
            'gender' => $gender,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => TunisianIdentity::email($firstName, $lastName),
            'guardian_name' => TunisianIdentity::firstName(Gender::Male).' '.$lastName,
            'occupation' => 'résidente',
            'national_id_issued_on' => fake()->dateTimeBetween('-6 years', '-1 year'),
            'national_id_issued_place' => TunisianIdentity::city(),
        ]);
        $this->students->push($student);

        return $student;
    }

    private function stay(Student $student, Bed $bed, Carbon $start, ?Carbon $end, ?Carbon $plannedEnd = null): Stay
    {

        $stay = Stay::query()->create([
            'student_id' => $student->id,
            'bed_id' => $bed->id,
            'status' => $end === null ? StayStatus::Active : StayStatus::Ended,
            'start_date' => $start,
            'end_date' => $end,
            'planned_end_date' => $plannedEnd ?? $end,
            'monthly_fee' => $bed->room->monthly_fee,
            'deposit' => $bed->room->monthly_fee,
            'deposit_returned' => $end === null ? null : (fake()->boolean(90) ? $bed->room->monthly_fee : (float) $bed->room->monthly_fee - 50),
            'with_meals' => false,
            'created_by' => $this->reception->id,
        ]);
        $stay->forceFill(['created_at' => $start->copy()->subDays(fake()->numberBetween(3, 20))])->save();

        return $stay;
    }

    private function createPendingRequests(): void
    {
        foreach ([Gender::Female, Gender::Female, Gender::Female] as $gender) {
            $student = $this->newStudent($gender);
            Stay::query()->create([
                'student_id' => $student->id,
                'status' => StayStatus::Pending,
                'start_date' => '2026-10-01',
                'planned_end_date' => '2027-06-30',
                'monthly_fee' => 0,
                'deposit' => 0,
                'with_meals' => false,
                'notes' => fake()->randomElement(['Chambre calme si possible.', 'Je préfère une chambre à deux.', 'Inscrite sur liste d\'attente : le foyer est complet.']),
            ])->forceFill(['created_at' => now()->subDays(fake()->numberBetween(1, 6))])->save();
        }
    }

    /**
     * Factures de septembre 2025 à ce mois-ci ; la plupart payées avant le 5, quelques retards et impayés.
     */
    private function billAndCollect(): void
    {
        $month = Carbon::parse('2025-09-01');
        while ($month->lessThanOrEqualTo(now()->startOfMonth())) {
            app(GenerateMonthlyInvoices::class)->handle($month);
            $month->addMonth();
        }

        $currentPeriod = now()->format('Y-m');
        $planned = collect();

        foreach (Invoice::query()->with('student')->orderBy('period')->get() as $invoice) {
            $monthStart = Carbon::parse($invoice->period.'-01');
            $isCurrent = $invoice->period === $currentPeriod;
            $roll = fake()->numberBetween(1, 100);

            [$day, $share] = match (true) {
                $roll <= ($isCurrent ? 74 : 88) => [fake()->numberBetween(1, 5), 1],
                $roll <= ($isCurrent ? 80 : 96) => [fake()->numberBetween(6, $isCurrent ? max(6, now()->day - 1) : 25), 1],
                $roll <= ($isCurrent ? 82 : 98) => [fake()->numberBetween(1, 5), 0.5],
                default => [null, 0],
            };
            if ($day === null) {
                continue;
            }

            $planned->push([
                'student' => $invoice->student,
                'amount' => Money::fromMillimes((int) round(Money::toMillimes($invoice->amount) * $share)),
                'paid_at' => $monthStart->copy()->day($day)->setTime(fake()->numberBetween(8, 17), fake()->numberBetween(0, 59)),
            ]);
        }

        foreach ($planned->sortBy('paid_at') as $payment) {
            Auth::guard('web')->setUser(fake()->boolean(70) ? $this->reception : $this->accountant);
            $method = fake()->randomElement([PaymentMethod::Cash, PaymentMethod::Cash, PaymentMethod::Cash, PaymentMethod::Transfer, PaymentMethod::Card, PaymentMethod::Cheque]);

            app(RecordPayment::class)->handle(
                $payment['student'],
                $payment['amount'],
                $method,
                $payment['paid_at'],
                match ($method) {
                    PaymentMethod::Transfer => 'VIR-'.fake()->numerify('########'),
                    PaymentMethod::Cheque => 'CHQ '.fake()->numerify('#######'),
                    default => null,
                },
            );
        }

        Auth::guard('web')->setUser($this->manager);
    }

    /**
     * Les résidents partis ont soldé leur compte le jour du départ : seuls les résidents actuels restent en alerte.
     */
    private function settleDepartedDebts(): void
    {
        Auth::guard('web')->setUser($this->accountant);

        $departed = Student::query()->withBalance()->whereDoesntHave('stays', fn ($q) => $q->where('status', StayStatus::Active))->get();
        foreach ($departed as $student) {
            $balance = (float) $student->balance();
            $lastStay = $student->stays()->whereNotNull('end_date')->latest('end_date')->first();
            if ($balance <= 0 || $lastStay === null) {
                continue;
            }

            app(RecordPayment::class)->handle($student, $balance, PaymentMethod::Cash, $lastStay->end_date->copy()->setTime(10, 0), null, 'Régularisation au départ');
        }

        Auth::guard('web')->setUser($this->manager);
    }

    /**
     * Charges courantes d'un foyer tunisien (STEG, SONEDE, Internet, alimentation…), validées par le gérant.
     */
    private function createExpenses(): void
    {
        $categories = ExpenseCategory::query()->pluck('id', 'name');
        foreach (['Électricité' => 1600, 'Internet' => 200, 'Alimentation' => 5500, 'Produits d\'entretien' => 350, 'Entretien et réparations' => 800, 'Salaires' => 5400] as $name => $budget) {
            ExpenseCategory::query()->where('name', $name)->update(['monthly_budget' => $budget]);
        }

        $month = Carbon::parse('2025-09-01');
        while ($month->lessThanOrEqualTo(now()->startOfMonth())) {
            $winter = in_array($month->month, [11, 12, 1, 2, 3], true);
            $summer = in_array($month->month, [7, 8], true);

            $this->expense($categories['Électricité'], $month, fake()->randomFloat(3, $winter ? 1300 : 800, $winter ? 1750 : 1250), 'STEG', 'Facture d\'électricité');
            $this->expense($categories['Internet'], $month, 189, 'Topnet', 'Abonnement fibre 100 Mbps');
            $this->expense($categories['Salaires'], $month, 5400, null, 'Salaires : 2 agents d\'entretien, 1 gardien de nuit');
            $this->expense($categories['Produits d\'entretien'], $month, fake()->randomFloat(3, 160, 330), fake()->randomElement(['Monoprix', 'Magasin Général', 'Aziza']), 'Produits d\'entretien et d\'hygiène');
            if (! $summer) {
                $this->expense($categories['Alimentation'], $month, fake()->randomFloat(3, 3800, 5600), fake()->randomElement(['Marché de gros de Bir El Kassaa', 'Carrefour La Marsa']), 'Denrées pour la restauration');
            }
            if ($month->month % 3 === 0) {
                $this->expense($categories['Eau'], $month, fake()->randomFloat(3, 420, 690), 'SONEDE', 'Facture d\'eau du trimestre');
            }
            if ($winter) {
                $this->expense($categories['Gaz'], $month, fake()->randomFloat(3, 280, 560), 'STEG', 'Gaz de ville');
            }
            if (fake()->boolean(55)) {
                $this->expense($categories['Entretien et réparations'], $month, fake()->randomFloat(3, 60, 950), fake()->randomElement(['Plomberie Ben Amor', 'Électricité Jebali', 'Menuiserie El Fath']), fake()->randomElement(['Remplacement de robinetterie', 'Réparation de l\'éclairage du couloir', 'Réparation de portes et serrures', 'Chauffe-eau du 2e étage']));
            }
            if (fake()->boolean(30)) {
                $this->expense($categories['Fournitures'], $month, fake()->randomFloat(3, 45, 240), 'Librairie Al Kitab', 'Fournitures de bureau et registres');
            }
            $month->addMonth();
        }

        // Ce mois-ci : quelques dépenses attendent la validation du gérant, une a été refusée
        Expense::query()->whereBetween('spent_on', [now()->startOfMonth(), now()])->latest('spent_on')->limit(3)
            ->update(['status' => ExpenseStatus::Pending, 'reviewed_by' => null, 'reviewed_at' => null]);
        $this->expense($categories['Divers'], now()->subDays(12), 95, 'Café du coin', 'Collation réunion', ExpenseStatus::Rejected, 'Dépense personnelle, non prise en charge');
    }

    private function expense(int $categoryId, Carbon $month, float $amount, ?string $supplier, string $description, ExpenseStatus $status = ExpenseStatus::Approved, ?string $rejection = null): void
    {
        $spentOn = $month->copy()->day(min(now()->isSameMonth($month) ? now()->day : 28, fake()->numberBetween(2, 26)));

        $expense = Expense::query()->create([
            'expense_category_id' => $categoryId,
            'amount' => $amount,
            'spent_on' => $spentOn,
            'supplier' => $supplier,
            'description' => $description,
            'status' => $status,
            'created_by' => $this->accountant->id,
            'reviewed_by' => $status === ExpenseStatus::Pending ? null : $this->manager->id,
            'reviewed_at' => $status === ExpenseStatus::Pending ? null : $spentOn->copy()->addDays(fake()->numberBetween(0, 3)),
            'rejection_reason' => $rejection,
        ]);
        $expense->forceFill(['created_at' => $spentOn, 'updated_at' => $spentOn])->save();
    }

    private function createMaintenanceRequests(): void
    {
        $issues = [
            [MaintenanceCategory::Plumbing, 'Le robinet de la douche fuit', 'Joint et flexible remplacés'],
            [MaintenanceCategory::Electricity, 'Prise électrique hors service', 'Prise remplacée'],
            [MaintenanceCategory::Heating, 'Le climatiseur ne refroidit plus', 'Recharge de gaz effectuée'],
            [MaintenanceCategory::Locks, 'La serrure de la porte se bloque', 'Cylindre changé'],
            [MaintenanceCategory::Internet, 'Pas de Wi-Fi dans la chambre', 'Répéteur installé dans le couloir'],
            [MaintenanceCategory::Furniture, 'Lit cassé (latte)', 'Lattes remplacées'],
            [MaintenanceCategory::Plumbing, 'Chasse d\'eau qui coule en continu', 'Mécanisme remplacé'],
            [MaintenanceCategory::Electricity, 'Ampoule du plafonnier grillée', 'Ampoule LED posée'],
            [MaintenanceCategory::Cleaning, 'Moisissures au plafond de la salle d\'eau', 'Traitement anti-humidité et peinture'],
            [MaintenanceCategory::Heating, 'Radiateur froid', 'Purge du radiateur'],
        ];

        $stays = Stay::query()->whereIn('status', [StayStatus::Active, StayStatus::Ended])->whereNotNull('bed_id')->with('bed')->get();
        foreach ($issues as [$category, $title, $note]) {
            $stay = $stays->random();
            $reportedAt = $stay->start_date->copy()->addDays(fake()->numberBetween(10, 90))->setTime(fake()->numberBetween(8, 22), 0);
            if ($reportedAt->isFuture() || ($stay->end_date && $reportedAt->greaterThan($stay->end_date))) {
                $reportedAt = $stay->start_date->copy()->addDays(5);
            }
            $this->maintenance($stay, $category, $title, MaintenanceStatus::Resolved, $reportedAt, $note);
        }

        $current = Stay::query()->where('status', StayStatus::Active)->with('bed')->get();
        $this->maintenance($current->random(), MaintenanceCategory::Plumbing, 'Fuite d\'eau sous le lavabo', MaintenanceStatus::Open, now()->subHours(5), null, MaintenancePriority::Urgent);
        $this->maintenance($current->random(), MaintenanceCategory::Furniture, 'Armoire : porte décrochée', MaintenanceStatus::Open, now()->subDays(2));
        $this->maintenance($current->random(), MaintenanceCategory::Electricity, 'Le néon du bureau clignote', MaintenanceStatus::InProgress, now()->subDays(3));
        $this->maintenance($current->random(), MaintenanceCategory::Other, 'Demande de changement de chambre', MaintenanceStatus::Rejected, now()->subDays(8), 'Ce n\'est pas une panne : adressez-vous à l\'accueil');
    }

    private function maintenance(Stay $stay, MaintenanceCategory $category, string $title, MaintenanceStatus $status, Carbon $reportedAt, ?string $note = null, MaintenancePriority $priority = MaintenancePriority::Normal): void
    {
        $closed = in_array($status, [MaintenanceStatus::Resolved, MaintenanceStatus::Rejected], true);

        $request = MaintenanceRequest::query()->create([
            'student_id' => $stay->student_id,
            'room_id' => $stay->bed->room_id,
            'category' => $category,
            'priority' => $priority,
            'title' => $title,
            'status' => $status,
            'handled_by' => $status === MaintenanceStatus::Open ? null : $this->reception->id,
            'resolution_note' => $note,
            'resolved_at' => $closed ? $reportedAt->copy()->addDays(fake()->numberBetween(1, 4)) : null,
        ]);
        $request->forceFill(['created_at' => $reportedAt, 'updated_at' => $reportedAt])->save();
    }

    /**
     * Trois pointeuses, un ID pointeuse par résident, deux semaines de passages (sorties le matin, retours le soir).
     */
    private function createAccessData(): void
    {
        Auth::guard('web')->setUser($this->reception);

        $gate = AccessDevice::query()->firstOrCreate(['serial_number' => 'CQZ7232960101'], [
            'name' => 'Portail principal', 'location' => 'Entrée du foyer', 'purpose' => DevicePurpose::Both,
            'ip_address' => '192.168.1.201', 'last_seen_at' => now()->subSeconds(20), 'is_active' => true,
        ]);
        $blockB = AccessDevice::query()->firstOrCreate(['serial_number' => 'CQZ7232960102'], [
            'name' => 'Porte des étages', 'location' => 'Accès aux chambres (1er et 2e étage)', 'purpose' => DevicePurpose::Access,
            'direction' => AccessDirection::In, 'ip_address' => '192.168.1.202', 'last_seen_at' => now()->subSeconds(35), 'is_active' => true,
        ]);
        AccessDevice::query()->firstOrCreate(['serial_number' => 'BOCK203460088'], [
            'name' => 'Pointeuse du personnel', 'location' => 'Bureau de l\'accueil', 'purpose' => DevicePurpose::Attendance,
            'ip_address' => '192.168.1.210', 'last_seen_at' => now()->subHours(3), 'is_active' => true,
        ]);

        $residents = Student::query()
            ->whereHas('stays', fn ($q) => $q->where('status', StayStatus::Active))
            ->with('activeStay.bed.room.building')
            ->orderBy('last_name')
            ->get();

        foreach ($residents as $student) {
            app(AssignAccessIdentity::class)->handle($student, cardNumber: fake()->boolean(60) ? fake()->numerify('00########') : null);
        }
        app(SuspendAccess::class)->handle($residents->random(), 'Badge perdu, nouveau badge commandé');

        // Les pointeuses ont déjà récupéré et exécuté les commandes
        DeviceCommand::query()->update(['status' => DeviceCommandStatus::Done, 'return_code' => '0', 'sent_at' => now()->subMinutes(2), 'completed_at' => now()->subMinute()]);
        AccessIdentity::query()->update(['synced_at' => now()->subMinute()]);

        $identities = AccessIdentity::query()->get()->keyBy('holder_id');
        $blockDay = now()->startOfMonth()->day(Invoice::blockDay());
        $rows = [];

        foreach ($residents as $student) {
            $identity = $identities->get($student->id);
            $isGirl = $student->activeStay->bed->room->building->gender === BuildingGender::Female;
            $blocked = $student->invoices()->toBlock()->exists() || ! $identity->is_enabled;

            for ($day = now()->subDays(13)->startOfDay(); $day->lessThanOrEqualTo(today()); $day->addDay()) {
                if ($day->lessThan($student->activeStay->start_date) || ($blocked && $day->greaterThanOrEqualTo($blockDay)) || ($day->isWeekend() && fake()->boolean(45))) {
                    continue;
                }

                $out = $day->copy()->setTime(fake()->numberBetween(7, 10), fake()->numberBetween(0, 59), fake()->numberBetween(0, 59));
                $late = fake()->boolean(7);
                $in = $late
                    ? $day->copy()->setTime(23, fake()->numberBetween(5, 59), fake()->numberBetween(0, 59))
                    : $day->copy()->setTime(fake()->numberBetween(16, 22), fake()->numberBetween(0, 59), fake()->numberBetween(0, 59));

                foreach ([[$out, AccessDirection::Out, $gate], [$in, AccessDirection::In, $isGirl && fake()->boolean(60) ? $blockB : $gate]] as [$at, $direction, $device]) {
                    if ($at->isFuture()) {
                        continue;
                    }
                    $rows[] = [
                        'access_device_id' => $device->id,
                        'pin' => $identity->pin,
                        'holder_type' => $student->getMorphClass(),
                        'holder_id' => $student->id,
                        'direction' => $direction->value,
                        'verify_mode' => $identity->card_number && fake()->boolean(50) ? 'Badge' : 'Empreinte',
                        'granted' => true,
                        'occurred_at' => $at->toDateTimeString(),
                        'source' => 'device',
                        'created_at' => $at->toDateTimeString(),
                        'updated_at' => $at->toDateTimeString(),
                    ];
                }
            }
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            AccessLog::query()->insert($chunk);
        }

        Auth::guard('web')->setUser($this->manager);
    }
}
