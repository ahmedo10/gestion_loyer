<?php

namespace App\Http\Middleware;

use App\Models\Student;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Espace résident fermé : toute page de /etudiant (connexion comprise) renvoie vers le site public,
 * et une session résidente encore ouverte est fermée.
 */
class EnsureStudentSpaceIsOpen
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Student::spaceIsOpen()) {
            return $next($request);
        }

        if (auth('student')->check()) {
            auth('student')->logout();
        }

        return redirect()->route('home');
    }
}
