<?php

namespace App\Http\Controllers;

use App\Support\BusinessProfile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Sert le logo et les photos du site (dossier site du disque public), sans dépendre du lien public/storage.
 */
class ShowSiteMediaController extends Controller
{
    public function __invoke(string $path): StreamedResponse
    {
        abort_unless(BusinessProfile::isMediaPath($path) && Storage::disk('public')->exists($path), 404);

        return Storage::disk('public')->response($path, null, [
            'Cache-Control' => 'public, max-age=604800',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'",
        ]);
    }
}
