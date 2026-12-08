<?php

namespace App\Models;

use App\Enums\DeviceCommandStatus;
use Database\Factories\DeviceCommandFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Commande ADMS en file d'attente pour un terminal (ajout, blocage d'un utilisateur...).
 */
#[Fillable(['access_device_id', 'command', 'status', 'return_code', 'sent_at', 'completed_at'])]
class DeviceCommand extends Model
{
    /** @use HasFactory<DeviceCommandFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => DeviceCommandStatus::class,
            'sent_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * Commande ADMS qui crée ou met à jour une personne sur la pointeuse (le nom est limité à 24 caractères ASCII).
     */
    public static function userInfo(AccessIdentity $identity, string $name): string
    {
        $name = str($name)->ascii()->replaceMatches('/[^A-Za-z0-9 .\'-]/', '')->limit(24, '')->toString();

        return "DATA UPDATE USERINFO PIN={$identity->pin}\tName={$name}\tPri=0\tPasswd=\tCard={$identity->card_number}\tGrp=1";
    }

    /**
     * Commande ADMS qui retire la personne de la pointeuse : elle ne peut plus passer.
     */
    public static function deleteUser(string $pin): string
    {
        return "DATA DELETE USERINFO PIN={$pin}";
    }

    /**
     * ID pointeuse visé par une commande USERINFO, s'il y en a un.
     */
    public function targetPin(): ?string
    {
        return preg_match('/USERINFO PIN=([^\t\s]+)/', $this->command, $matches) === 1 ? $matches[1] : null;
    }

    /**
     * @return BelongsTo<AccessDevice, $this>
     */
    public function device(): BelongsTo
    {
        return $this->belongsTo(AccessDevice::class, 'access_device_id');
    }
}
