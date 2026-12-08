<?php

namespace App\Actions\Access;

use App\Exceptions\AccessRuleException;
use App\Models\AccessDevice;
use App\Models\AccessIdentity;
use App\Models\ActivityLog;
use App\Models\DeviceCommand;
use App\Models\Student;

/**
 * Attribue ou modifie l'ID pointeuse (PIN) et le badge d'un résident, puis met à jour les pointeuses.
 */
class AssignAccessIdentity
{
    public function __construct(private SyncAccessRights $syncAccessRights) {}

    /**
     * @param  string|null  $pin  null = prochain numéro libre
     *
     * @throws AccessRuleException
     */
    public function handle(Student $student, ?string $pin = null, ?string $cardNumber = null): AccessIdentity
    {
        $pin = filled($pin) ? trim($pin) : AccessIdentity::nextPin();
        $cardNumber = filled($cardNumber) ? strtoupper(trim($cardNumber)) : null;

        if (preg_match('/^[1-9][0-9]{0,8}$/', $pin) !== 1) {
            throw new AccessRuleException('L\'ID pointeuse doit être un nombre de 1 à 9 chiffres, sans zéro au début.');
        }
        if ($cardNumber !== null && preg_match('/^[0-9A-Z]{4,20}$/', $cardNumber) !== 1) {
            throw new AccessRuleException('Le numéro de badge ne contient que des chiffres et des lettres (4 à 20).');
        }

        $identity = $student->accessIdentity()->first();
        $taken = AccessIdentity::query()->whereKeyNot($identity?->getKey())
            ->where(fn ($q) => $q->where('pin', $pin)->when($cardNumber, fn ($q) => $q->orWhere('card_number', $cardNumber)))
            ->first();
        if ($taken !== null) {
            throw new AccessRuleException($taken->pin === $pin ? "L'ID pointeuse {$pin} est déjà attribué." : "Le badge {$cardNumber} est déjà attribué.");
        }

        $previousPin = $identity?->pin;
        $identity = $student->accessIdentity()->updateOrCreate([], ['pin' => $pin, 'card_number' => $cardNumber])->refresh();

        if ($previousPin !== null && $previousPin !== $pin) {
            // L'ancien ID est retiré des pointeuses avant que le nouveau n'y soit créé
            foreach (AccessDevice::query()->controllingAccess()->get() as $device) {
                $device->commands()->create(['command' => DeviceCommand::deleteUser($previousPin)]);
            }
        }

        ActivityLog::record('access.assign', $student, ['pin' => $pin, 'card' => $cardNumber]);
        $this->syncAccessRights->handle([$student->setRelation('accessIdentity', $identity)], force: true);

        return $identity;
    }
}
