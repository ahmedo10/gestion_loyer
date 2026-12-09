<?php

namespace Tests\Feature\Leasing;

use App\Actions\Contracts\AddAmendment;
use App\Actions\Contracts\ApplyRentRevision;
use App\Actions\Contracts\CreateContract;
use App\Actions\Contracts\RegisterContract;
use App\Actions\Contracts\RenewContract;
use App\Actions\Contracts\SignContract;
use App\Actions\Contracts\TerminateContract;
use App\Enums\AmendmentKind;
use App\Enums\ContractLanguage;
use App\Enums\ContractStatus;
use App\Enums\LeaseStatus;
use App\Enums\Role;
use App\Exceptions\LeasingRuleException;
use App\Filament\Resources\Contracts\Pages\ListContracts;
use App\Filament\Resources\Contracts\Pages\ViewContract;
use App\Filament\Resources\Contracts\RelationManagers\AmendmentsRelationManager;
use App\Models\Contract;
use App\Models\Lease;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class ContractLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-10-14');
        $this->actingAs(User::factory()->role(Role::Manager)->create());
    }

    public function test_a_contract_takes_the_lease_terms_and_a_yearly_number(): void
    {
        $lease = $this->activeLease();

        $contract = app(CreateContract::class)->handle($lease, ContractLanguage::Arabic);

        $this->assertSame('CTR-2026-0001', $contract->number);
        $this->assertSame(ContractStatus::Draft, $contract->status);
        $this->assertSame(ContractLanguage::Arabic, $contract->language);
        $this->assertSame('850.000', $contract->rent_amount);
        $this->assertSame('2027-08-31', $contract->end_date->toDateString());
    }

    public function test_a_lease_has_only_one_open_contract_and_must_be_occupied(): void
    {
        $lease = $this->activeLease();
        app(CreateContract::class)->handle($lease, ContractLanguage::French);

        $this->assertRuleBroken(fn () => app(CreateContract::class)->handle($lease, ContractLanguage::French), 'déjà le contrat CTR-2026-0001');

        $ended = Lease::factory()->create(['status' => LeaseStatus::Ended]);
        $this->assertRuleBroken(fn () => app(CreateContract::class)->handle($ended, ContractLanguage::French), 'réservée ou en cours');
    }

    public function test_signing_freezes_the_text_and_registration_records_the_formalities(): void
    {
        $contract = app(CreateContract::class)->handle($this->activeLease(), ContractLanguage::French);

        $contract = app(SignContract::class)->handle($contract, today());
        $this->assertSame(ContractStatus::Signed, $contract->status);
        $this->assertSame(['fr', 'ar'], array_keys($contract->signed_content));

        $this->assertRuleBroken(fn () => app(SignContract::class)->handle($contract, today()), 'brouillon');

        $contract = app(RegisterContract::class)->handle($contract, ['legalized_on' => '2026-10-14', 'legalization_office' => 'Municipalité de Tunis']);
        $this->assertSame(ContractStatus::Signed, $contract->status);

        $contract = app(RegisterContract::class)->handle($contract, [
            'legalized_on' => '2026-10-14',
            'registered_on' => '2026-10-14',
            'registration_office' => 'Recette des finances Tunis',
            'registration_number' => '458712',
            'registration_fees' => '25',
        ]);
        $this->assertSame(ContractStatus::Registered, $contract->status);
        $this->assertSame('25.000', $contract->registration_fees);

        $this->assertRuleBroken(fn () => app(RegisterContract::class)->handle($contract, ['registered_on' => '2026-12-01']), 'entre la signature et aujourd');
    }

    public function test_an_amendment_revises_the_rent_or_extends_the_contract_and_updates_the_lease(): void
    {
        $contract = $this->signedContract();

        $rentChange = app(AddAmendment::class)->handle($contract, ['kind' => AmendmentKind::RentChange, 'effective_on' => '2026-11-01', 'new_rent_amount' => 900]);
        $extension = app(AddAmendment::class)->handle($contract, ['kind' => 'extension', 'effective_on' => '2026-11-01', 'new_end_date' => '2027-12-31']);

        $this->assertSame([1, 2], [$rentChange->number, $extension->number]);
        $this->assertSame('850.000', $rentChange->previous_rent);
        $contract = $contract->fresh();
        $this->assertSame('900.000', $contract->currentRent());
        $this->assertSame('2027-12-31', $contract->currentEndDate()->toDateString());
        $this->assertSame('850.000', $contract->rent_amount);
        $this->assertSame('900.000', $contract->lease->fresh()->rent_amount);
        $this->assertSame('2027-12-31', $contract->lease->fresh()->planned_end_date->toDateString());

        $this->assertRuleBroken(fn () => app(AddAmendment::class)->handle($contract, ['kind' => 'extension', 'effective_on' => '2026-11-01', 'new_end_date' => '2027-06-30']), 'postérieure');
    }

    public function test_the_amendment_prints_in_both_languages(): void
    {
        $contract = $this->signedContract();
        $amendment = app(AddAmendment::class)->handle($contract, ['kind' => 'rent_change', 'effective_on' => '2026-11-01', 'new_rent_amount' => 900]);

        $this->get(route('contracts.amendments.show', ['contract' => $contract, 'amendment' => $amendment]))
            ->assertOk()
            ->assertSee('Avenant n° 1 au contrat de location n° '.$contract->number)
            ->assertSee('neuf cent dinars');
        $this->get(route('contracts.amendments.show', ['contract' => $contract, 'amendment' => $amendment, 'lang' => 'ar']))
            ->assertOk()
            ->assertSee('ملحق عدد 1');
    }

    public function test_renewing_closes_the_contract_and_opens_a_draft_that_follows_it(): void
    {
        $contract = $this->signedContract();

        $renewal = app(RenewContract::class)->handle($contract, Carbon::parse('2027-09-01'), Carbon::parse('2028-08-31'), 892.5, ContractLanguage::French);

        $this->assertSame(ContractStatus::Renewed, $contract->fresh()->status);
        $this->assertSame(ContractStatus::Draft, $renewal->status);
        $this->assertSame($contract->id, $renewal->renewed_from_id);
        $this->assertSame('CTR-2026-0002', $renewal->number);
        $this->assertSame('892.500', $renewal->lease->fresh()->rent_amount);
        $this->assertSame('2028-08-31', $renewal->lease->fresh()->planned_end_date->toDateString());

        $this->assertRuleBroken(fn () => app(RenewContract::class)->handle($renewal, Carbon::parse('2028-09-01'), null, 900, ContractLanguage::French), 'en vigueur ou expiré');
    }

    public function test_termination_and_expiry_close_a_contract_in_force(): void
    {
        $terminated = app(TerminateContract::class)->handle($this->signedContract(), today(), 'Congé du locataire');
        $this->assertSame(ContractStatus::Terminated, $terminated->status);
        $this->assertSame('Congé du locataire', $terminated->termination_reason);

        $expiring = Contract::factory()->signed()->create(['end_date' => '2026-10-13']);
        $extended = Contract::factory()->signed()->create(['end_date' => '2026-10-13']);
        $extended->amendments()->create(['number' => 1, 'kind' => AmendmentKind::Extension, 'effective_on' => '2026-10-01', 'new_end_date' => '2027-10-13']);

        $this->artisan('loyer:expire-contracts')->assertSuccessful();

        $this->assertSame(ContractStatus::Expired, $expiring->fresh()->status);
        $this->assertSame(ContractStatus::Signed, $extended->fresh()->status);
    }

    public function test_the_yearly_revision_raises_the_rent_at_each_due_anniversary_with_an_amendment(): void
    {
        $lease = Lease::factory()->create(['status' => LeaseStatus::Active, 'start_date' => '2024-10-01', 'planned_end_date' => '2027-09-30', 'rent_amount' => 800]);
        $contract = app(CreateContract::class)->handle($lease, ContractLanguage::French);
        $this->assertSame('5.00', $contract->rent_increase_rate);
        app(SignContract::class)->handle($contract, Carbon::parse('2024-10-01'));

        $amendments = app(ApplyRentRevision::class)->handle($contract);

        $this->assertSame(['2025-10-01', '2026-10-01'], array_map(fn ($amendment): string => $amendment->effective_on->toDateString(), $amendments));
        $this->assertSame(['840.000', '882.000'], array_map(fn ($amendment): string => $amendment->new_rent_amount, $amendments));
        $this->assertSame(AmendmentKind::RentChange, $amendments[0]->kind);
        $this->assertSame('882.000', $lease->fresh()->rent_amount);
        $this->assertSame([], $contract->fresh(['lease', 'amendments'])->dueRentRevisions());

        $this->assertRuleBroken(fn () => app(ApplyRentRevision::class)->handle($contract), 'Aucune révision');
    }

    public function test_the_nightly_task_applies_only_recent_anniversaries_unless_catching_up(): void
    {
        $recent = $this->signedContractStartingOn('2025-10-01');
        $old = $this->signedContractStartingOn('2025-06-01');

        $this->artisan('loyer:apply-rent-revisions')->assertSuccessful();

        $this->assertSame('840.000', $recent->lease->fresh()->rent_amount);
        $this->assertSame('800.000', $old->lease->fresh()->rent_amount);

        $this->artisan('loyer:apply-rent-revisions', ['--rattrapage' => true])->assertSuccessful();

        $this->assertSame('840.000', $old->lease->fresh()->rent_amount);
        $this->assertSame('840.000', $recent->lease->fresh()->rent_amount);
    }

    public function test_the_revision_rate_is_printed_in_the_contract_and_a_zero_rate_disables_it(): void
    {
        $contract = app(CreateContract::class)->handle($this->activeLease(), ContractLanguage::French);
        $contract->update(['rent_increase_rate' => 3.5]);

        $this->get(route('contracts.show', ['contract' => $contract, 'lang' => 'fr']))->assertOk()->assertSee('trois virgule cinq pour cent (3,5 %)', false);

        $contract->update(['rent_increase_rate' => 0]);
        $this->assertFalse($contract->fresh('lease')->hasRentRevision());
        $this->assertNull(app(CreateContract::class)->handle(Lease::factory()->shortTerm()->create(), ContractLanguage::French)->rent_increase_rate);
    }

    public function test_the_contract_page_offers_the_due_revision(): void
    {
        $contract = $this->signedContractStartingOn('2025-10-01');

        Livewire::test(ViewContract::class, ['record' => $contract->getRouteKey()])
            ->assertActionVisible('applyRevision')
            ->callAction('applyRevision')
            ->assertHasNoActionErrors();

        $this->assertSame('840.000', $contract->lease->fresh()->rent_amount);

        Livewire::test(ViewContract::class, ['record' => $contract->getRouteKey()])
            ->assertActionHidden('applyRevision');
    }

    public function test_the_contract_screens_drive_the_lifecycle(): void
    {
        $lease = $this->activeLease();

        Livewire::test(ListContracts::class)
            ->callAction('createContract', data: ['lease_id' => $lease->id, 'language' => 'fr', 'special_clauses' => 'Pas d\'animaux.'])
            ->assertHasNoActionErrors();

        $contract = Contract::query()->sole();
        $this->assertSame('Pas d\'animaux.', $contract->special_clauses);

        Livewire::test(ViewContract::class, ['record' => $contract->getRouteKey()])
            ->callAction('sign', data: ['signed_on' => '2026-10-14'])
            ->assertHasNoActionErrors();
        $this->assertSame(ContractStatus::Signed, $contract->fresh()->status);

        Livewire::test(AmendmentsRelationManager::class, ['ownerRecord' => $contract->fresh(), 'pageClass' => ViewContract::class])
            ->callTableAction('addAmendment', data: ['kind' => 'rent_change', 'effective_on' => '2026-11-01', 'new_rent_amount' => 880])
            ->assertHasNoTableActionErrors();
        $this->assertSame('880.000', $lease->fresh()->rent_amount);

        $this->get(ListContracts::getUrl())->assertOk()->assertSee($contract->number);
    }

    public function test_the_accountant_reads_contracts_but_only_the_manager_deletes_a_draft(): void
    {
        $draft = Contract::factory()->create();
        $signed = Contract::factory()->signed()->create();
        $accountant = User::factory()->role(Role::Accountant)->create();

        $this->assertTrue($accountant->can('view', $draft));
        $this->assertFalse($accountant->can('update', $draft));
        $this->assertTrue(auth()->user()->can('delete', $draft));
        $this->assertFalse(auth()->user()->can('delete', $signed));
    }

    private function activeLease(): Lease
    {
        return Lease::factory()->create([
            'status' => LeaseStatus::Active,
            'start_date' => '2026-09-01',
            'planned_end_date' => '2027-08-31',
            'rent_amount' => 850,
            'deposit' => 1700,
        ]);
    }

    private function signedContract(): Contract
    {
        $contract = app(CreateContract::class)->handle($this->activeLease(), ContractLanguage::French);

        return app(SignContract::class)->handle($contract, today());
    }

    private function signedContractStartingOn(string $start): Contract
    {
        $lease = Lease::factory()->create([
            'status' => LeaseStatus::Active,
            'start_date' => $start,
            'planned_end_date' => Carbon::parse($start)->addYears(3)->subDay(),
            'rent_amount' => 800,
        ]);
        $contract = app(CreateContract::class)->handle($lease, ContractLanguage::French);

        return app(SignContract::class)->handle($contract, Carbon::parse($start))->load('lease');
    }

    private function assertRuleBroken(callable $operation, string $message): void
    {
        try {
            $operation();
        } catch (LeasingRuleException $exception) {
            $this->assertStringContainsString($message, $exception->getMessage());

            return;
        }

        $this->fail('Une LeasingRuleException était attendue.');
    }
}
