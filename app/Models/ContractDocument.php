<?php

namespace App\Models;

use App\Enums\ContractDocumentKind;
use Database\Factories\ContractDocumentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * Pièce du dossier d'un contrat (scan du contrat signé, CIN, état des lieux…), stockée sur le disque privé.
 */
#[Fillable(['contract_id', 'kind', 'title', 'path', 'uploaded_by'])]
class ContractDocument extends Model
{
    /** @use HasFactory<ContractDocumentFactory> */
    use HasFactory;

    public const DISK = 'local';

    public const DIRECTORY = 'contracts';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => ContractDocumentKind::class,
        ];
    }

    protected static function booted(): void
    {
        static::deleted(fn (ContractDocument $document) => Storage::disk(self::DISK)->delete($document->path));
    }

    /**
     * @return BelongsTo<Contract, $this>
     */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /**
     * Lien signé, valable dix minutes, pour ouvrir le fichier privé.
     */
    public function temporaryUrl(): string
    {
        return Storage::disk(self::DISK)->temporaryUrl($this->path, now()->addMinutes(10));
    }
}
