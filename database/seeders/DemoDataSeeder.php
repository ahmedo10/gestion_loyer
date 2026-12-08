<?php

namespace Database\Seeders;

use App\Actions\Billing\GenerateMonthlyInvoices;
use App\Actions\Billing\InvoiceBooking;
use App\Actions\Billing\RecordPayment;
use App\Actions\Leasing\CreateLease;
use App\Actions\Leasing\EndLease;
use App\Enums\ExpenseStatus;
use App\Enums\InvoiceStatus;
use App\Enums\LeaseKind;
use App\Enums\MaintenanceCategory;
use App\Enums\MaintenancePriority;
use App\Enums\MaintenanceStatus;
use App\Enums\PaymentMethod;
use App\Enums\PropertyStatus;
use App\Enums\PropertyType;
use App\Enums\RentalMode;
use App\Enums\Role;
use App\Models\Building;
use App\Models\ChargeType;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\MaintenanceRequest;
use App\Models\Payment;
use App\Models\Property;
use App\Models\Setting;
use App\Models\Tenant;
use App\Models\User;
use Database\Factories\TunisianIdentity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * Données de démonstration : un propriétaire qui loue maisons, appartements, locaux et matériel,
 * au mois ou à la journée, de janvier 2026 à aujourd'hui.
 *
 * php artisan db:seed --class=DemoDataSeeder — ne fait rien si des paiements existent déjà.
 */
class DemoDataSeeder extends Seeder
{
    private const START = '2026-01-01';

    private User $manager;

    private User $accountant;

    private User $reception;

    public function run(): void
    {
        if (Payment::query()->exists()) {
            $this->command->warn('Des paiements existent déjà : les données de démonstration ne sont pas ajoutées.');

            return;
        }

        // Script ponctuel : le chargement paresseux des relations reste lisible ici
        Model::preventLazyLoading(false);
        fake()->seed(2026);

        $this->call(DatabaseSeeder::class);
        $this->prepareStaffAndSettings();
        $properties = $this->createProperties();
        $this->createLongTermLeases($properties);
        $this->createShortTermRentals($properties);
        $this->billAndCollect();
        $this->createExpenses($properties);
        $this->createMaintenanceRequests();

        $this->command->info(sprintf(
            '%d biens, %d locataires, %d locations, %d factures, %d paiements, %d dépenses, %d demandes de maintenance.',
            Property::query()->count(), Tenant::query()->count(), Lease::query()->count(), Invoice::query()->count(),
            Payment::query()->count(), Expense::query()->count(), MaintenanceRequest::query()->count(),
        ));
    }

    private function prepareStaffAndSettings(): void
    {
        $this->manager = $this->staff('gerant@loyer.test', 'Mohamed Ben Salah', Role::Manager);
        $this->accountant = $this->staff('comptable@loyer.test', 'Leila Trabelsi', Role::Accountant);
        $this->reception = $this->staff('accueil@loyer.test', 'Sami Jaziri', Role::Reception);

        foreach ([
            'business_name' => 'Atlas Location',
            'business_manager_name' => 'M. Mohamed Ben Salah',
            'business_address' => '12 rue du Lac Léman, Les Berges du Lac',
            'business_postal_code' => '1053',
            'business_city' => 'Tunis',
            'business_phone' => '+216 71 960 000',
            'business_email' => 'contact@atlas-location.test',
            'site_opening_hours' => 'Du lundi au samedi, 9 h – 18 h',
            'site_about' => 'Atlas Location met en location ses propres biens : appartements et maisons au mois, villas et studios pour les vacances, bureaux et locaux commerciaux, ainsi qu\'un véhicule et du matériel à la journée.
Un seul interlocuteur du contrat à la restitution, des biens entretenus et des quittances remises à chaque paiement.',
            'currency' => 'DT',
            'invoice_due_day' => '5',
        ] as $name => $value) {
            Setting::put($name, $value);
        }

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
     * Le parc : clé => [type, nom, mode, loyer mensuel, tarif journalier, caution, attributs].
     *
     * @return array<string, Property>
     */
    private function createProperties(): array
    {
        $jasmins = Building::query()->create(['name' => 'Résidence Les Jasmins', 'address' => 'Avenue Habib Bourguiba', 'city' => 'Ariana']);
        $menzah = Building::query()->create(['name' => 'Immeuble El Menzah', 'address' => 'Rue Ibn Khaldoun', 'city' => 'Tunis']);

        $catalog = [
            'jasmins_s1' => [PropertyType::Apartment, 'Appartement S+1 Les Jasmins', RentalMode::LongTerm, 650, 0, 1300, ['building_id' => $jasmins->id, 'floor' => 1, 'area' => 68, 'rooms_count' => 2]],
            'jasmins_s2' => [PropertyType::Apartment, 'Appartement S+2 Les Jasmins', RentalMode::LongTerm, 850, 0, 1700, ['building_id' => $jasmins->id, 'floor' => 2, 'area' => 95, 'rooms_count' => 3]],
            'jasmins_s3' => [PropertyType::Apartment, 'Appartement S+3 Les Jasmins', RentalMode::LongTerm, 1100, 0, 2200, ['building_id' => $jasmins->id, 'floor' => 3, 'area' => 128, 'rooms_count' => 4]],
            'jasmins_studio' => [PropertyType::Studio, 'Studio meublé Les Jasmins', RentalMode::Both, 550, 90, 1100, ['building_id' => $jasmins->id, 'floor' => 0, 'area' => 38, 'rooms_count' => 1, 'furnished' => true]],
            'menzah_office1' => [PropertyType::Office, 'Bureau 101 El Menzah', RentalMode::LongTerm, 900, 0, 2700, ['building_id' => $menzah->id, 'floor' => 1, 'area' => 70, 'rooms_count' => 3]],
            'menzah_office2' => [PropertyType::Office, 'Bureau 102 El Menzah', RentalMode::LongTerm, 750, 0, 2250, ['building_id' => $menzah->id, 'floor' => 1, 'area' => 55, 'rooms_count' => 2]],
            'menzah_shop' => [PropertyType::Shop, 'Local commercial El Menzah', RentalMode::LongTerm, 1600, 0, 4800, ['building_id' => $menzah->id, 'floor' => 0, 'area' => 85]],
            'sousse_house' => [PropertyType::House, 'Maison S+3 avec jardin', RentalMode::LongTerm, 1200, 0, 2400, ['address' => 'Rue de la Corniche', 'city' => 'Sousse', 'area' => 160, 'rooms_count' => 4]],
            'hammamet_villa' => [PropertyType::Villa, 'Villa avec piscine Hammamet', RentalMode::ShortTerm, 0, 380, 1000, ['address' => 'Zone touristique Yasmine', 'city' => 'Hammamet', 'area' => 240, 'rooms_count' => 5, 'furnished' => true]],
            'marsa_studio' => [PropertyType::Studio, 'Studio vue mer La Marsa', RentalMode::ShortTerm, 0, 130, 300, ['address' => 'Corniche de La Marsa', 'city' => 'La Marsa', 'floor' => 4, 'area' => 35, 'rooms_count' => 1, 'furnished' => true]],
            'benarous_warehouse' => [PropertyType::Warehouse, 'Dépôt zone industrielle', RentalMode::LongTerm, 1800, 0, 5400, ['address' => 'Zone industrielle', 'city' => 'Ben Arous', 'area' => 400]],
            'mornag_land' => [PropertyType::Land, 'Terrain clôturé Mornag', RentalMode::LongTerm, 400, 0, 800, ['city' => 'Mornag', 'area' => 2500]],
            'car' => [PropertyType::Vehicle, 'Kia Picanto automatique', RentalMode::ShortTerm, 0, 95, 500, ['identifier' => '215 TU 4821']],
            'generator' => [PropertyType::Equipment, 'Groupe électrogène 20 kVA', RentalMode::ShortTerm, 0, 70, 400, ['identifier' => 'GE-20-0457']],
            'manouba_apartment' => [PropertyType::Apartment, 'Appartement S+2 Manouba', RentalMode::LongTerm, 700, 0, 1400, ['address' => 'Route de Mateur', 'city' => 'Manouba', 'floor' => 1, 'area' => 90, 'rooms_count' => 3, 'status' => PropertyStatus::Maintenance, 'notes' => 'Rénovation de la cuisine en cours']],
        ];

        $properties = [];
        foreach ($catalog as $key => [$type, $name, $mode, $monthly, $daily, $deposit, $attributes]) {
            $properties[$key] = Property::query()->create([
                'reference' => Property::nextReference($type),
                'name' => $name,
                'type' => $type,
                'rental_mode' => $mode,
                'monthly_rent' => $monthly,
                'daily_rate' => $daily,
                'deposit' => $deposit,
                'status' => PropertyStatus::Available,
                ...$attributes,
            ]);
        }

        return $properties;
    }

    /**
     * Baux au mois : [bien, locataire société ?, début, fin effective ou null, durée prévue en mois].
     *
     * @param  array<string, Property>  $properties
     */
    private function createLongTermLeases(array $properties): void
    {
        $leases = [
            ['jasmins_s1', false, '2026-01-01', '2026-06-30', 12],
            ['jasmins_s1', false, '2026-08-01', null, 12],
            ['jasmins_s2', false, '2026-01-01', null, 24],
            ['jasmins_s3', false, '2026-03-15', null, 12],
            ['jasmins_studio', false, '2026-01-01', '2026-05-31', 6],
            ['menzah_office1', true, '2026-01-01', null, 36],
            ['menzah_office2', true, '2026-04-01', null, 36],
            ['menzah_shop', true, '2026-02-01', null, 36],
            ['sousse_house', false, '2026-01-01', null, 12],
            ['benarous_warehouse', true, '2026-05-01', null, 24],
            ['mornag_land', false, '2026-01-01', '2026-09-30', 12],
        ];

        $syndic = ChargeType::query()->where('name', 'Syndic')->first();
        $parking = ChargeType::query()->where('name', 'Parking')->first();

        foreach ($leases as [$key, $isCompany, $start, $end, $months]) {
            $property = $properties[$key];
            $lease = app(CreateLease::class)->handle($this->newTenant($isCompany), $property, [
                'kind' => LeaseKind::LongTerm,
                'start_date' => $start,
                'planned_end_date' => Carbon::parse($start)->addMonths($months)->subDay(),
                'deposit' => $property->deposit,
                'hand_over_now' => true,
            ]);

            if ($property->building_id !== null) {
                $lease->charges()->create(['charge_type_id' => $syndic->id, 'amount' => $syndic->default_amount, 'start_date' => $start, 'status' => 'active']);
            }
            if (in_array($key, ['jasmins_s3', 'menzah_office1'], true)) {
                $lease->charges()->create(['charge_type_id' => $parking->id, 'amount' => $parking->default_amount, 'start_date' => $start, 'status' => 'active']);
            }

            if ($end !== null) {
                app(EndLease::class)->handle($lease, Carbon::parse($end), $property->deposit);
            }
        }

        // Une signature à venir : le studio repasse en location au mois après la saison courte
        app(CreateLease::class)->handle($this->newTenant(false), $properties['jasmins_studio'], [
            'kind' => LeaseKind::LongTerm,
            'start_date' => today()->addDays(10),
            'planned_end_date' => today()->addDays(10)->addYear()->subDay(),
            'deposit' => $properties['jasmins_studio']->deposit,
        ]);
    }

    /**
     * Locations à la journée : des séjours successifs depuis le début de l'année, un séjour en cours et des réservations à venir.
     *
     * @param  array<string, Property>  $properties
     */
    private function createShortTermRentals(array $properties): void
    {
        $cleaning = ChargeType::query()->where('name', 'Ménage de fin de séjour')->first();
        $profiles = [
            'hammamet_villa' => [[3, 10], [4, 30], true],
            'marsa_studio' => [[2, 7], [2, 15], true],
            'car' => [[1, 6], [1, 10], false],
            'generator' => [[1, 4], [3, 20], false],
            'jasmins_studio' => [[2, 6], [3, 12], true],
        ];

        foreach ($profiles as $key => [[$minDays, $maxDays], [$minGap, $maxGap], $withCleaning]) {
            $property = $properties[$key];
            $cursor = $key === 'jasmins_studio' ? Carbon::parse('2026-06-05') : Carbon::parse(self::START)->addDays(fake()->numberBetween(3, 20));
            $limit = $key === 'jasmins_studio' ? today()->addDays(9) : today()->addDays(45);

            while ($cursor->lt($limit)) {
                $days = fake()->numberBetween($minDays, $maxDays);
                $until = $cursor->copy()->addDays($days);
                if ($until->gt($limit)) {
                    break;
                }

                $startsInPast = ! $cursor->isAfter(today());
                $lease = app(CreateLease::class)->handle($this->newTenant(false), $property, [
                    'kind' => LeaseKind::ShortTerm,
                    'start_date' => $cursor->copy(),
                    'planned_end_date' => $until,
                    'deposit' => $property->deposit,
                    'hand_over_now' => $startsInPast,
                ]);

                if ($withCleaning) {
                    $lease->charges()->create(['charge_type_id' => $cleaning->id, 'amount' => $cleaning->default_amount, 'start_date' => $cursor->copy(), 'status' => 'active']);
                    app(InvoiceBooking::class)->handle($lease);
                }

                if ($startsInPast && $until->lte(today())) {
                    app(EndLease::class)->handle($lease->refresh(), $until, $property->deposit);
                }

                $cursor = $until->copy()->addDays(fake()->numberBetween($minGap, $maxGap));
            }
        }
    }

    private function newTenant(bool $isCompany): Tenant
    {
        $factory = Tenant::factory();

        return ($isCompany ? $factory->company() : $factory)->create([
            'national_id_issued_on' => fake()->dateTimeBetween('-10 years', '-1 year'),
            'national_id_issued_place' => fake()->randomElement(['Tunis', 'Ariana', 'Sousse', 'Sfax', 'Nabeul']),
            'address' => TunisianIdentity::streetAddress(),
        ]);
    }

    /**
     * Loyers mensuels générés depuis janvier ; la plupart réglés à temps, quelques retards et impayés.
     */
    private function billAndCollect(): void
    {
        $month = Carbon::parse(self::START);
        while ($month->lessThanOrEqualTo(now()->startOfMonth())) {
            app(GenerateMonthlyInvoices::class)->handle($month);
            $month->addMonth();
        }

        $planned = collect();
        $invoices = Invoice::query()
            ->with('tenant')
            ->where('status', '!=', InvoiceStatus::Cancelled)
            ->where('due_date', '<=', today())
            ->orderBy('due_date')
            ->get();

        foreach ($invoices as $invoice) {
            $isRecent = $invoice->due_date->gt(today()->subDays(40));
            $roll = fake()->numberBetween(1, 100);

            [$delay, $share] = match (true) {
                $roll <= ($isRecent ? 72 : 86) => [fake()->numberBetween(-4, 0), 1],
                $roll <= ($isRecent ? 80 : 95) => [fake()->numberBetween(1, 20), 1],
                $roll <= ($isRecent ? 84 : 98) => [fake()->numberBetween(0, 5), 0.5],
                default => [null, 0],
            };
            if ($delay === null) {
                continue;
            }

            $paidAt = $invoice->due_date->copy()->addDays($delay)->min(today());
            $planned->push([
                'tenant' => $invoice->tenant,
                'amount' => round((float) $invoice->amount * $share, 3),
                'paid_at' => $paidAt->setTime(fake()->numberBetween(9, 17), fake()->numberBetween(0, 59))->min(now()),
            ]);
        }

        foreach ($planned->sortBy('paid_at') as $payment) {
            Auth::guard('web')->setUser(fake()->boolean(60) ? $this->reception : $this->accountant);
            $method = fake()->randomElement([PaymentMethod::Cash, PaymentMethod::Transfer, PaymentMethod::Transfer, PaymentMethod::Cheque, PaymentMethod::Card]);

            app(RecordPayment::class)->handle(
                $payment['tenant'],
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
     * Charges du propriétaire : taxes, assurances, syndic, réparations, ménage et entretien du véhicule.
     *
     * @param  array<string, Property>  $properties
     */
    private function createExpenses(array $properties): void
    {
        $categories = ExpenseCategory::query()->pluck('id', 'name');
        foreach (['Entretien et réparations' => 1500, 'Syndic et copropriété' => 600, 'Ménage et linge' => 500, 'Véhicules et matériel' => 400] as $name => $budget) {
            ExpenseCategory::query()->where('name', $name)->update(['monthly_budget' => $budget]);
        }

        $month = Carbon::parse(self::START);
        while ($month->lessThanOrEqualTo(now()->startOfMonth())) {
            $this->expense($categories['Syndic et copropriété'], $month, 320, 'Syndic Les Jasmins', 'Charges de copropriété', $properties['jasmins_s2']);
            $this->expense($categories['Syndic et copropriété'], $month, 210, 'Syndic El Menzah', 'Charges de copropriété', $properties['menzah_shop']);
            $this->expense($categories['Ménage et linge'], $month, fake()->randomFloat(3, 180, in_array($month->month, [6, 7, 8], true) ? 650 : 320), 'Pressing Yasmine', 'Ménage et linge des locations courtes', $properties['hammamet_villa']);
            $this->expense($categories['Frais bancaires'], $month, 18.5, 'Banque', 'Frais de tenue de compte');
            if (fake()->boolean(60)) {
                $key = fake()->randomElement(array_keys($properties));
                $this->expense($categories['Entretien et réparations'], $month, fake()->randomFloat(3, 80, 1200), fake()->randomElement(['Plomberie Ben Amor', 'Électricité Jebali', 'Peinture El Fath', 'Clim Service']), fake()->randomElement(['Remplacement de robinetterie', 'Réparation du chauffe-eau', 'Peinture après départ du locataire', 'Entretien de la climatisation', 'Changement de serrure']), $properties[$key]);
            }
            if ($month->month % 2 === 0) {
                $this->expense($categories['Véhicules et matériel'], $month, fake()->randomFloat(3, 90, 380), 'Garage Mourad', 'Vidange et entretien', $properties['car']);
            }
            $month->addMonth();
        }

        $this->expense($categories['Taxes et impôts'], Carbon::parse('2026-03-01'), 1240, 'Recette des finances', 'Taxe sur les immeubles bâtis');
        $this->expense($categories['Assurances'], Carbon::parse('2026-01-01'), 2150, 'Assurances Salim', 'Assurance multirisque des biens');
        $this->expense($categories['Assurances'], Carbon::parse('2026-01-01'), 980, 'Assurances Salim', 'Assurance tous risques du véhicule', $properties['car']);
        $this->expense($categories['Entretien et réparations'], Carbon::parse('2026-11-01'), 6800, 'Menuiserie Hannibal', 'Rénovation de la cuisine', $properties['manouba_apartment']);

        // Ce mois-ci : quelques dépenses attendent la validation du gérant, une a été refusée
        Expense::query()->whereBetween('spent_on', [now()->startOfMonth(), now()])->latest('spent_on')->limit(2)
            ->update(['status' => ExpenseStatus::Pending, 'reviewed_by' => null, 'reviewed_at' => null]);
        $this->expense($categories['Divers'], now()->subDays(6), 75, 'Café du coin', 'Collation', null, ExpenseStatus::Rejected, 'Dépense personnelle, non prise en charge');
    }

    private function expense(int $categoryId, Carbon $month, float $amount, ?string $supplier, string $description, ?Property $property = null, ExpenseStatus $status = ExpenseStatus::Approved, ?string $rejection = null): void
    {
        $spentOn = $month->copy()->day(min(now()->isSameMonth($month) ? now()->day : 28, fake()->numberBetween(2, 26)));

        $expense = Expense::query()->create([
            'expense_category_id' => $categoryId,
            'property_id' => $property?->id,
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
            [MaintenanceCategory::Plumbing, 'Fuite sous l\'évier de la cuisine', 'Siphon et joints remplacés'],
            [MaintenanceCategory::Electricity, 'Disjoncteur qui saute', 'Prise défectueuse remplacée'],
            [MaintenanceCategory::Heating, 'Climatiseur en panne', 'Recharge de gaz effectuée'],
            [MaintenanceCategory::Locks, 'Serrure de la porte d\'entrée bloquée', 'Cylindre changé'],
            [MaintenanceCategory::Mechanical, 'Voyant moteur allumé', 'Capteur remplacé au garage'],
            [MaintenanceCategory::Plumbing, 'Chauffe-eau sans eau chaude', 'Résistance remplacée'],
            [MaintenanceCategory::Furniture, 'Store de la baie vitrée cassé', 'Store réparé'],
        ];

        $leases = Lease::query()->whereNotNull('start_date')->where('start_date', '<=', today()->subDays(15))->whereIn('status', ['active', 'ended'])->get();
        foreach ($issues as [$category, $title, $note]) {
            $lease = $category === MaintenanceCategory::Mechanical
                ? $leases->where('property_id', Property::query()->where('type', PropertyType::Vehicle)->value('id'))->random()
                : $leases->random();
            $reportedAt = $lease->start_date->copy()->addDays(fake()->numberBetween(1, 10))->min(today()->subDays(5))->setTime(fake()->numberBetween(8, 20), 0);
            $this->maintenance($lease, $category, $title, MaintenanceStatus::Resolved, $reportedAt, $note);
        }

        $current = Lease::query()->active()->get();
        $this->maintenance($current->random(), MaintenanceCategory::Plumbing, 'Dégât des eaux au plafond de la salle de bains', MaintenanceStatus::Open, now()->subHours(6), null, MaintenancePriority::Urgent);
        $this->maintenance($current->random(), MaintenanceCategory::Electricity, 'Éclairage de la cage d\'escalier en panne', MaintenanceStatus::InProgress, now()->subDays(2));
        $this->maintenance($current->random(), MaintenanceCategory::Other, 'Demande de repeindre le salon', MaintenanceStatus::Rejected, now()->subDays(9), 'À la charge du locataire selon le contrat');
    }

    private function maintenance(Lease $lease, MaintenanceCategory $category, string $title, MaintenanceStatus $status, Carbon $reportedAt, ?string $note = null, MaintenancePriority $priority = MaintenancePriority::Normal): void
    {
        $closed = in_array($status, [MaintenanceStatus::Resolved, MaintenanceStatus::Rejected], true);

        $request = MaintenanceRequest::query()->create([
            'tenant_id' => $lease->tenant_id,
            'property_id' => $lease->property_id,
            'category' => $category,
            'priority' => $priority,
            'title' => $title,
            'status' => $status,
            'handled_by' => $status === MaintenanceStatus::Open ? null : $this->reception->id,
            'resolution_note' => $note,
            'resolved_at' => $closed ? $reportedAt->copy()->addDays(fake()->numberBetween(1, 4))->min(now()) : null,
        ]);
        $request->forceFill(['created_at' => $reportedAt, 'updated_at' => $reportedAt])->save();
    }
}
