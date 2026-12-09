<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Taux de révision annuelle du loyer prévu au contrat (appliqué à chaque date anniversaire).
     * Les contrats longue durée existants reprennent les 5 % de l'article « Révision du loyer » du modèle.
     */
    public function up(): void
    {
        Schema::table('contracts', function (Blueprint $table) {
            $table->decimal('rent_increase_rate', 5, 2)->nullable()->after('rent_amount');
        });

        DB::table('contracts')
            ->whereIn('lease_id', DB::table('leases')->where('kind', 'long_term')->select('id'))
            ->update(['rent_increase_rate' => 5]);

        // Modèle de contrat personnalisé : le taux écrit en dur devient la variable du contrat
        $articles = Setting::listOf('contract_articles');
        if ($articles !== null) {
            Setting::putList('contract_articles', array_map(fn (array $article): array => [
                ...$article,
                'body' => str_replace('cinq pour cent (5 %)', '{contrat.taux_revision_lettres} ({contrat.taux_revision})', (string) ($article['body'] ?? '')),
                'body_ar' => str_replace('خمسة بالمائة (5%)', '{contrat.taux_revision_lettres} ({contrat.taux_revision})', (string) ($article['body_ar'] ?? '')),
            ], $articles));
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('contracts', function (Blueprint $table) {
            $table->dropColumn('rent_increase_rate');
        });
    }
};
