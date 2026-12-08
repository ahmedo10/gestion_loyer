<?php

namespace Tests\Feature\Billing;

use App\Actions\Billing\AddInvoiceLine;
use App\Actions\Billing\CreateExtraInvoice;
use App\Actions\Billing\RecordPayment;
use App\Actions\Billing\RemoveInvoiceLine;
use App\Enums\InvoiceKind;
use App\Enums\InvoiceLineType;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Exceptions\BillingRuleException;
use App\Filament\Pages\ManageSettings;
use App\Filament\Resources\Invoices\Pages\ManageInvoices;
use App\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Filament\Resources\Invoices\RelationManagers\LinesRelationManager;
use App\Filament\Resources\Tenants\Pages\ViewTenant;
use App\Filament\Resources\Tenants\RelationManagers\InvoicesRelationManager;
use App\Models\ActivityLog;
use App\Models\Invoice;
use App\Models\Setting;
use App\Models\Lease;
use App\Models\Tenant;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class InvoiceAdjustmentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-10-15 10:00');
        $this->actingAs(User::factory()->role(Role::Accountant)->create());
    }

    public function test_a_discount_lowers_the_invoice_and_turns_an_overpayment_into_an_advance(): void
    {
        $invoice = $this->paidInvoice(280);

        $line = app(AddInvoiceLine::class)->handle($invoice, InvoiceLineType::Discount, 'Remise fidélité', 30);

        $invoice->refresh();
        $this->assertSame('-30.000', $line->amount);
        $this->assertSame('250.000', $invoice->amount);
        $this->assertSame(InvoiceStatus::Paid, $invoice->status);
        $this->assertSame(['rent', 'discount'], $invoice->lines->pluck('type.value')->all());
        $this->assertSame('-30.000', $invoice->tenant->balance());
        $this->assertTrue(ActivityLog::query()->where('action', 'invoice.adjust')->exists());
    }

    public function test_a_fee_raises_the_invoice_and_reopens_it(): void
    {
        $invoice = $this->paidInvoice(280);

        app(AddInvoiceLine::class)->handle($invoice, InvoiceLineType::Fee, 'Clé perdue', 15);

        $invoice->refresh();
        $this->assertSame('295.000', $invoice->amount);
        $this->assertSame(InvoiceStatus::Partial, $invoice->status);

        app(RemoveInvoiceLine::class)->handle($invoice->lines()->where('type', InvoiceLineType::Fee)->sole());

        $this->assertSame('280.000', $invoice->fresh()->amount);
        $this->assertSame(InvoiceStatus::Paid, $invoice->fresh()->status);
    }

    public function test_adjustments_are_refused_when_they_make_no_sense(): void
    {
        $invoice = Invoice::factory()->create(['amount' => 100]);
        $cancelled = Invoice::factory()->create(['status' => InvoiceStatus::Cancelled]);

        foreach ([
            [fn () => app(AddInvoiceLine::class)->handle($invoice, InvoiceLineType::Discount, 'Trop', 150), 'La remise dépasse le montant de la facture'],
            [fn () => app(AddInvoiceLine::class)->handle($invoice, InvoiceLineType::Fee, 'Rien', 0), 'Le montant doit être positif.'],
            [fn () => app(AddInvoiceLine::class)->handle($cancelled, InvoiceLineType::Fee, 'Frais', 10), 'Cette facture est annulée.'],
        ] as [$operation, $message]) {
            try {
                $operation();
                $this->fail('Ajustement accepté à tort : '.$message);
            } catch (BillingRuleException $exception) {
                $this->assertStringStartsWith($message, $exception->getMessage());
            }
        }

        $this->expectExceptionMessage('Le loyer ne se retire pas');
        app(AddInvoiceLine::class)->handle($invoice, InvoiceLineType::Fee, 'Frais', 10);
        app(RemoveInvoiceLine::class)->handle($invoice->lines()->where('type', InvoiceLineType::Rent)->sole());
    }

    public function test_a_specific_invoice_is_created_without_lease_and_settled_like_rent(): void
    {
        $tenant = Tenant::factory()->create();
        app(RecordPayment::class)->handle($tenant, 50, PaymentMethod::Cash, now());

        $invoice = app(CreateExtraInvoice::class)->handle($tenant, 'Dégâts appartement APP-0001', Carbon::parse('2026-10-01'), Carbon::parse('2026-10-22'), [
            ['type' => 'fee', 'label' => 'Remplacement de la porte d\'armoire', 'amount' => 90],
            ['type' => 'discount', 'label' => 'Prise en charge partielle', 'amount' => 20],
        ]);

        $this->assertSame(InvoiceKind::Extra, $invoice->kind);
        $this->assertNull($invoice->lease_id);
        $this->assertSame('70.000', $invoice->amount);
        $this->assertSame('50.000', $invoice->paid_amount);
        $this->assertSame(InvoiceStatus::Partial, $invoice->status);
        $this->assertSame('Dégâts appartement APP-0001 · Octobre 2026', $invoice->title);
    }

    public function test_screens_create_view_and_adjust_invoices(): void
    {
        $tenant = Tenant::factory()->create();
        $rent = Invoice::factory()->create(['amount' => 280]);

        Livewire::test(ManageInvoices::class)
            ->callAction('createExtraInvoice', data: [
                'tenant_id' => $tenant->id,
                'label' => 'Frais de dossier',
                'period' => '2026-10',
                'lines' => [['type' => 'fee', 'label' => 'Dossier 2026-2027', 'amount' => 25]],
                'due_date' => '2026-10-22',
            ])
            ->assertHasNoActionErrors()
            ->assertNotified('Facture créée pour '.$tenant->full_name.'.');

        $this->assertSame('25.000', Invoice::query()->where('kind', InvoiceKind::Extra)->sole()->amount);

        Livewire::test(ViewInvoice::class, ['record' => $rent->id])
            ->assertSee('Loyer')
            ->callAction('addInvoiceLine', data: ['type' => 'discount', 'label' => 'Geste commercial', 'amount' => 30])
            ->assertNotified('Facture ajustée.');

        $this->assertSame('250.000', $rent->fresh()->amount);

        $discount = $rent->lines()->where('type', InvoiceLineType::Discount)->sole();
        Livewire::test(LinesRelationManager::class, ['ownerRecord' => $rent, 'pageClass' => ViewInvoice::class])
            ->assertCanSeeTableRecords([$discount])
            ->assertActionHidden(TestAction::make('removeInvoiceLine')->table($rent->lines()->where('type', InvoiceLineType::Rent)->sole()))
            ->callAction(TestAction::make('removeInvoiceLine')->table($discount))
            ->assertNotified('Ligne retirée.');

        $this->assertSame('280.000', $rent->fresh()->amount);
    }

    public function test_a_specific_invoice_is_created_from_the_tenant_file(): void
    {
        $tenant = Tenant::factory()->create();

        Livewire::test(InvoicesRelationManager::class, ['ownerRecord' => $tenant, 'pageClass' => ViewTenant::class])
            ->callAction(TestAction::make('createExtraInvoice')->table(), data: [
                'label' => 'Nuits supplémentaires',
                'period' => '2026-10',
                'lines' => [['type' => 'fee', 'label' => 'Remise en état de la peinture', 'amount' => 30]],
                'due_date' => '2026-10-22',
            ])
            ->assertNotified('Facture créée pour '.$tenant->full_name.'.');

        $this->assertSame('30.000', $tenant->invoices()->sole()->amount);
    }

    public function test_reception_cannot_adjust_or_create_invoices(): void
    {
        $invoice = Invoice::factory()->create();
        $this->actingAs(User::factory()->role(Role::Reception)->create());

        Livewire::test(ViewInvoice::class, ['record' => $invoice->id])->assertActionHidden('addInvoiceLine');
        Livewire::test(ManageInvoices::class)->assertActionHidden('createExtraInvoice');
    }

    public function test_the_billing_mode_is_configured_in_the_settings(): void
    {
        $this->actingAs(User::factory()->role(Role::Manager)->create());

        Livewire::test(ManageSettings::class)
            ->assertFormFieldHidden('billing_month_start_day')
            ->fillForm(['billing_prorata' => '0'])
            ->assertFormFieldVisible('billing_month_start_day')
            ->fillForm(['billing_month_start_day' => 5])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('0', Setting::valueOf('billing_prorata'));
        $this->assertSame('5', Setting::valueOf('billing_month_start_day'));
    }

    private function paidInvoice(float $amount): Invoice
    {
        $invoice = Invoice::factory()->for(Lease::factory()->create())->create(['amount' => $amount, 'period' => '2026-10']);
        app(RecordPayment::class)->handle($invoice->tenant, $amount, PaymentMethod::Cash, now());

        return $invoice->fresh();
    }
}
