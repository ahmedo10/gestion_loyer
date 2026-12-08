<?php

namespace App\Models;

use App\Enums\InvoiceLineType;
use Database\Factories\InvoiceLineFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ligne d'une facture : loyer, frais ou remise (montant négatif). Le montant de la facture est leur somme.
 * Ajoutées et retirées par App\Actions\Billing\AddInvoiceLine et RemoveInvoiceLine.
 */
#[Fillable(['invoice_id', 'type', 'label', 'amount', 'is_automatic', 'created_by'])]
class InvoiceLine extends Model
{
    /** @use HasFactory<InvoiceLineFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => InvoiceLineType::class,
            'amount' => 'decimal:3',
            'is_automatic' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
