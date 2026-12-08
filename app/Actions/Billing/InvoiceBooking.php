<?php

namespace App\Actions\Billing;

use App\Enums\InvoiceKind;
use App\Enums\InvoiceLineType;
use App\Enums\InvoiceStatus;
use App\Enums\LeaseKind;
use App\Models\ActivityLog;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Setting;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Facture d'une location courte durée : jours × tarif journalier, charges forfaitaires et remise permanente.
 * Appelée à la réservation puis à chaque changement de dates ou de tarif : les lignes automatiques
 * sont recalculées, les frais et remises ajoutés à la main sont conservés.
 */
class InvoiceBooking
{
    public function __construct(private RecalculateInvoice $recalculateInvoice) {}

    public function handle(Lease $lease): Invoice
    {
        if ($lease->kind !== LeaseKind::ShortTerm) {
            throw new InvalidArgumentException('Seule une location courte durée est facturée en une fois.');
        }

        return DB::transaction(function () use ($lease): Invoice {
            $lease->loadMissing(['tenant', 'property']);
            $days = $lease->billableDays();
            $until = $lease->start_date->copy()->addDays($days);
            $rentMillimes = Money::toMillimes($lease->rent_amount) * $days;
            $dueDays = max(0, (int) Setting::valueOf('booking_due_days'));

            $invoice = Invoice::query()
                ->where('lease_id', $lease->id)
                ->where('kind', InvoiceKind::Booking)
                ->lockForUpdate()
                ->first();

            $attributes = [
                'tenant_id' => $lease->tenant_id,
                'kind' => InvoiceKind::Booking,
                'period' => $lease->start_date->format('Y-m'),
                'label' => sprintf('%s · du %s au %s', $lease->property->displayName(), $lease->start_date->format('d/m/Y'), $until->format('d/m/Y')),
                'due_date' => $lease->start_date->copy()->addDays($dueDays),
            ];

            if ($invoice === null) {
                $invoice = Invoice::query()->create(['lease_id' => $lease->id, 'amount' => 0, 'paid_amount' => 0, 'status' => InvoiceStatus::Unpaid, ...$attributes]);
            } else {
                $invoice->update($attributes + ($invoice->status === InvoiceStatus::Cancelled ? ['status' => InvoiceStatus::Unpaid, 'paid_amount' => 0] : []));
            }

            $invoice->lines()->where('is_automatic', true)->delete();

            $invoice->lines()->create([
                'type' => InvoiceLineType::Rent,
                'label' => sprintf('Location %d jour%s × %s', $days, $days > 1 ? 's' : '', Money::format($lease->rent_amount)),
                'amount' => Money::fromMillimes($rentMillimes),
                'is_automatic' => true,
            ]);

            foreach ($lease->activeCharges()->with('chargeType')->get() as $charge) {
                if (Money::toMillimes($charge->amount) > 0) {
                    $invoice->lines()->create([
                        'type' => InvoiceLineType::Fee,
                        'label' => $charge->chargeType->name,
                        'amount' => $charge->amount,
                        'is_automatic' => true,
                    ]);
                }
            }

            $tenant = $lease->tenant;
            if ($tenant->hasStandingDiscount()) {
                $discountMillimes = $tenant->discount_type->millimesOf($rentMillimes, $tenant->discount_value);
                if ($discountMillimes > 0) {
                    $invoice->lines()->create([
                        'type' => InvoiceLineType::Discount,
                        'label' => 'Remise '.$tenant->standingDiscountLabel(),
                        'amount' => Money::fromMillimes(-$discountMillimes),
                        'is_automatic' => true,
                    ]);
                }
            }

            $this->recalculateInvoice->handle($invoice->load('tenant'));
            ActivityLog::record('invoice.booking', $invoice, ['lease' => $lease->reference, 'days' => $days]);

            return $invoice->fresh();
        });
    }
}
