<?php

namespace Tests;

use App\Models\Setting;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * L'espace résident est fermé par défaut : les tests qui l'utilisent l'ouvrent explicitement.
     */
    protected function openStudentSpace(): void
    {
        Setting::put('student_space_enabled', '1');
    }
}
