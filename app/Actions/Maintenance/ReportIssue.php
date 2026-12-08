<?php

namespace App\Actions\Maintenance;

use App\Enums\MaintenanceCategory;
use App\Enums\MaintenancePriority;
use App\Enums\MaintenanceStatus;
use App\Exceptions\MaintenanceRuleException;
use App\Models\ActivityLog;
use App\Models\MaintenanceRequest;
use App\Models\Property;
use App\Models\Tenant;

/**
 * Enregistre une panne, une réparation ou une réclamation sur un bien (ou d'ordre général),
 * signalée éventuellement par un locataire.
 */
class ReportIssue
{
    /**
     * @param  array{title: string, category: MaintenanceCategory|string, priority?: MaintenancePriority|string|null, description?: string|null}  $details
     *
     * @throws MaintenanceRuleException
     */
    public function handle(array $details, ?Property $property = null, ?Tenant $tenant = null): MaintenanceRequest
    {
        if (trim($details['title']) === '') {
            throw new MaintenanceRuleException('Décrivez le problème en quelques mots.');
        }

        $request = MaintenanceRequest::create([
            'tenant_id' => $tenant?->id,
            'property_id' => $property?->id,
            'category' => $details['category'],
            'priority' => $details['priority'] ?? MaintenancePriority::Normal,
            'title' => trim($details['title']),
            'description' => $details['description'] ?? null,
            'status' => MaintenanceStatus::Open,
        ]);

        ActivityLog::record('maintenance.report', $request);

        return $request;
    }
}
