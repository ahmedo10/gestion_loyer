<?php

namespace App\Models;

use App\Enums\InvoiceKind;
use App\Enums\InvoiceStatus;
use App\Support\Money;
use Database\Factories\InvoiceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Facture d'un locataire pour une période AAAA-MM : loyer mensuel d'une location longue durée, location courte durée
 * facturée en une fois (période = mois d'arrivée), ou facture spécifique sans location.
 * amount est la somme de ses lignes (loyer, frais, remises) ; paid_amount et status sont tenus à jour
 * par App\Actions\Billing\AllocatePayments.
 */
#[Fillable(['tenant_id', 'lease_id', 'kind', 'period', 'label', 'amount', 'paid_amount', 'due_date', 'status', 'notes'])]
class Invoice extends Model
{
    /** @use HasFactory<InvoiceFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => InvoiceStatus::class,
            'kind' => InvoiceKind::class,
            'amount' => 'decimal:3',
            'paid_amount' => 'decimal:3',
            'due_date' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * @return BelongsTo<Lease, $this>
     */
    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }

    /**
     * @return HasMany<InvoiceLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class)->orderBy('id');
    }

    /**
     * @return BelongsToMany<Payment, $this>
     */
    public function payments(): BelongsToMany
    {
        return $this->belongsToMany(Payment::class, 'payment_allocations')
            ->using(PaymentAllocation::class)
            ->withPivot('amount')
            ->withTimestamps();
    }

    /**
     * @return Attribute<string, never>
     */
    protected function balance(): Attribute
    {
        return Attribute::get(fn (): string => Money::fromMillimes(Money::toMillimes($this->amount) - Money::toMillimes($this->paid_amount)));
    }

    /**
     * « Octobre 2026 ».
     *
     * @return Attribute<string, never>
     */
    protected function periodLabel(): Attribute
    {
        return Attribute::get(fn (): string => ucfirst(Carbon::createFromFormat('Y-m-d', $this->period.'-01')->locale('fr')->translatedFormat('F Y')));
    }

    /**
     * Intitulé affiché : « Octobre 2026 » pour un loyer, le libellé pour une courte durée ou une facture spécifique.
     *
     * @return Attribute<string, never>
     */
    protected function title(): Attribute
    {
        return Attribute::get(fn (): string => match (true) {
            $this->kind === InvoiceKind::Extra && filled($this->label) => $this->label.' · '.$this->period_label,
            $this->kind === InvoiceKind::Booking && filled($this->label) => $this->label,
            $this->kind === InvoiceKind::Rent && filled($this->label) => $this->period_label.' · '.$this->label,
            default => $this->period_label,
        });
    }

    public function isOverdue(): bool
    {
        return in_array($this->status, [InvoiceStatus::Unpaid, InvoiceStatus::Partial], true)
            && $this->due_date->isBefore(today());
    }

    /**
     * Factures restant à payer (non soldées, non annulées).
     *
     * @param  Builder<Invoice>  $query
     */
    public function scopeOutstanding(Builder $query): void
    {
        $query->whereIn('status', [InvoiceStatus::Unpaid, InvoiceStatus::Partial]);
    }

    /**
     * @param  Builder<Invoice>  $query
     */
    public function scopeOverdue(Builder $query): void
    {
        $query->outstanding()->where('due_date', '<', today());
    }

}
