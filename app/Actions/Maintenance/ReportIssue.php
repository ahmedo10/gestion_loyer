<?php

namespace App\Actions\Maintenance;

use App\Enums\MaintenanceCategory;
use App\Enums\MaintenancePriority;
use App\Enums\MaintenanceStatus;
use App\Enums\StudentStatus;
use App\Exceptions\MaintenanceRuleException;
use App\Models\ActivityLog;
use App\Models\MaintenanceRequest;
use App\Models\Room;
use App\Models\Student;

/**
 * Enregistre une panne ou une réclamation, signalée par un résident (dans sa chambre) ou par le personnel.
 */
class ReportIssue
{
    /**
     * Au-delà, le résident attend qu'une de ses demandes soit traitée.
     */
    public const MAX_UNRESOLVED_PER_STUDENT = 3;

    /**
     * @param  array{title: string, category: MaintenanceCategory|string, priority?: MaintenancePriority|string|null, description?: string|null}  $details
     *
     * @throws MaintenanceRuleException
     */
    public function handle(array $details, ?Student $student = null, ?Room $room = null): MaintenanceRequest
    {
        if (trim($details['title']) === '') {
            throw new MaintenanceRuleException('Décrivez le problème en quelques mots.');
        }

        if ($student !== null) {
            $room = $this->roomOf($student);
        }

        $request = MaintenanceRequest::create([
            'student_id' => $student?->id,
            'room_id' => $room?->id,
            'category' => $details['category'],
            'priority' => $details['priority'] ?? MaintenancePriority::Normal,
            'title' => trim($details['title']),
            'description' => $details['description'] ?? null,
            'status' => MaintenanceStatus::Open,
        ]);

        ActivityLog::record('maintenance.report', $request);

        return $request;
    }

    /**
     * @throws MaintenanceRuleException
     */
    private function roomOf(Student $student): Room
    {
        if ($student->status !== StudentStatus::Active) {
            throw new MaintenanceRuleException('Votre dossier est archivé : contactez l\'administration.');
        }

        $stay = $student->activeStay()->with('bed.room')->first();
        if ($stay === null) {
            throw new MaintenanceRuleException('Vous devez être hébergé(e) au foyer pour signaler un problème.');
        }

        if ($student->maintenanceRequests()->unresolved()->count() >= self::MAX_UNRESOLVED_PER_STUDENT) {
            throw new MaintenanceRuleException('Vous avez déjà '.self::MAX_UNRESOLVED_PER_STUDENT.' signalements en cours : attendez qu\'ils soient traités.');
        }

        return $stay->bed->room;
    }
}
