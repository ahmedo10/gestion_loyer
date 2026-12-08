<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Accès à l'espace résident ouvert résident par résident (fermé par défaut) ; email facultatif.
     * Les résidents qui avaient déjà un mot de passe gardent leur accès.
     */
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->boolean('space_access')->default(false)->after('password');
            $table->string('email')->nullable()->change();
        });

        DB::table('students')->whereNotNull('password')->update(['space_access' => true]);
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropColumn('space_access');
        });
    }
};
