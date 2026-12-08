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
 * Facture d'un résident pour une période AAAA-MM : loyer mensuel d'un séjour, ou facture spécifique sans séjour.
 * amount est la somme de ses lignes (loyer, frais, remises) ; paid_amount et status sont tenus à jour
 * par App\Actions\Billing\AllocatePayments.
 */
#[Fillable(['student_id', 'stay_id', 'kind', 'period', 'label', 'amount', 'paid_amount', 'due_date', 'status', 'notes'])]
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
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * @return BelongsTo<Stay, $this>
     */
    public function stay(): BelongsTo
    {
        return $this->belongsTo(Stay::class);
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
     * Intitulé affiché : « Octobre 2026 » pour un loyer, le libellé pour une facture spécifique.
     *
     * @return Attribute<string, never>
     */
    protected function title(): Attribute
    {
        return Attribute::get(fn (): string => $this->kind === InvoiceKind::Extra && filled($this->label)
            ? $this->label.' · '.$this->period_label
            : $this->period_label);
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

    /**
     * Impayés dont le jour de blocage de leur mois est atteint (par défaut le 10).
     *
     * @param  Builder<Invoice>  $query
     */
    public function scopeToBlock(Builder $query): void
    {
        $query->overdue()->where('period', '<=', self::lastBlockablePeriod());
    }

    public function isToBlock(): bool
    {
        return $this->isOverdue() && $this->period <= self::lastBlockablePeriod();
    }

    /**
     * Dernier mois (AAAA-MM) dont le jour de blocage est atteint aujourd'hui.
     */
    public static function lastBlockablePeriod(): string
    {
        return today()->subDays(self::blockDay() - 1)->format('Y-m');
    }

    public static function blockDay(): int
    {
        return min(28, max(1, (int) Setting::valueOf('unpaid_block_day')));
    }
}
