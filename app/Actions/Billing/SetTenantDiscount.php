<?php

namespace App\Actions\Billing;

use App\Enums\DiscountType;
use App\Exceptions\BillingRuleException;
use App\Models\ActivityLog;
use App\Models\Tenant;
use App\Support\Money;

/**
 * Définit (ou retire, type null) la remise permanente d'un locataire.
 * Elle s'applique au loyer des prochaines factures générées ; les factures existantes ne changent pas.
 */
class SetTenantDiscount
{
    /**
     * @throws BillingRuleException
     */
    public function handle(Tenant $tenant, ?DiscountType $type, float|int|string|null $value = null, ?string $reason = null): Tenant
    {
        if ($type === null) {
            $tenant->update(['discount_type' => null, 'discount_value' => null, 'discount_reason' => null]);
            ActivityLog::record('tenant.discount_removed', $tenant);

            return $tenant;
        }

        $millimes = Money::toMillimes($value);

        if ($millimes <= 0) {
            throw new BillingRuleException('La remise doit être positive.');
        }

        if ($type === DiscountType::Percent && $millimes > 100_000) {
            throw new BillingRuleException('Une remise en pourcentage ne peut pas dépasser 100 %.');
        }

        if ($type === DiscountType::Amount && $millimes > Money::toMillimes(Money::MAX_RENT)) {
            throw new BillingRuleException('La remise dépasse le plafond d\'un loyer mensuel ('.Money::format(Money::MAX_RENT).').');
        }

        $tenant->update([
            'discount_type' => $type,
            'discount_value' => Money::fromMillimes($millimes),
            'discount_reason' => filled($reason) ? trim($reason) : null,
        ]);

        ActivityLog::record('tenant.discount_set', $tenant, ['type' => $type->value, 'value' => $tenant->discount_value, 'reason' => $tenant->discount_reason]);

        return $tenant;
    }
}
