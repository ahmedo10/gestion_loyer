<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Support\ContractTemplate;
use Illuminate\View\View;

/**
 * Aperçu du modèle de contrat avec une locataire fictive, réservé au gérant.
 */
class PreviewContractController extends Controller
{
    public function __invoke(): View
    {
        abort_unless(auth('web')->user()?->hasRole(Role::Manager), 403);

        return ShowContractController::contractView(ContractTemplate::sampleLease(), isPreview: true);
    }
}
