<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Dernier rapport envoyé par l'agent Smart PSS : résultat du passage et badges lus sur le contrôleur.
     */
    public function up(): void
    {
        Schema::table('access_devices', function (Blueprint $table) {
            $table->json('last_report')->nullable()->after('last_seen_at');
            $table->timestamp('last_report_at')->nullable()->after('last_report');
        });
    }

    public function down(): void
    {
        Schema::table('access_devices', function (Blueprint $table) {
            $table->dropColumn(['last_report', 'last_report_at']);
        });
    }
};
