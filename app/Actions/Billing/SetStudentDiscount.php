<?php

namespace App\Actions\Billing;

use App\Enums\DiscountType;
use App\Exceptions\BillingRuleException;
use App\Models\ActivityLog;
use App\Models\Student;
use App\Support\Money;

/**
 * Définit (ou retire, type null) la remise permanente d'un résident.
 * Elle s'applique au loyer des prochaines factures générées ; les factures existantes ne changent pas.
 */
class SetStudentDiscount
{
    /**
     * @throws BillingRuleException
     */
    public function handle(Student $student, ?DiscountType $type, float|int|string|null $value = null, ?string $reason = null): Student
    {
        if ($type === null) {
            $student->update(['discount_type' => null, 'discount_value' => null, 'discount_reason' => null]);
            ActivityLog::record('student.discount_removed', $student);

            return $student;
        }

        $millimes = Money::toMillimes($value);

        if ($millimes <= 0) {
            throw new BillingRuleException('La remise doit être positive.');
        }

        if ($type === DiscountType::Percent && $millimes > 100_000) {
            throw new BillingRuleException('Une remise en pourcentage ne peut pas dépasser 100 %.');
        }

        if ($type === DiscountType::Amount && $millimes > Money::toMillimes(Money::MAX_MONTHLY_FEE)) {
            throw new BillingRuleException('La remise dépasse le plafond d\'un loyer mensuel ('.Money::format(Money::MAX_MONTHLY_FEE).').');
        }

        $student->update([
            'discount_type' => $type,
            'discount_value' => Money::fromMillimes($millimes),
            'discount_reason' => filled($reason) ? trim($reason) : null,
        ]);

        ActivityLog::record('student.discount_set', $student, ['type' => $type->value, 'value' => $student->discount_value, 'reason' => $student->discount_reason]);

        return $student;
    }
}
