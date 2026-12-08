<?php

namespace App\Models;

use App\Enums\EmployeeStatus;
use Database\Factories\EmployeeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/**
 * Membre du personnel du foyer (gardien, agent d'entretien...), pointe sur les terminaux.
 */
#[Fillable(['full_name', 'job_title', 'phone', 'email', 'hired_on', 'status'])]
class Employee extends Model
{
    /** @use HasFactory<EmployeeFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => EmployeeStatus::class,
            'hired_on' => 'date',
        ];
    }

    /**
     * @return HasMany<EmployeeSchedule, $this>
     */
    public function schedules(): HasMany
    {
        return $this->hasMany(EmployeeSchedule::class);
    }

    /**
     * @return MorphOne<AccessIdentity, $this>
     */
    public function accessIdentity(): MorphOne
    {
        return $this->morphOne(AccessIdentity::class, 'holder');
    }
}
