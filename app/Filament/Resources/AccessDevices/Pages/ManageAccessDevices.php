<?php

namespace App\Filament\Resources\AccessDevices\Pages;

use App\Filament\Resources\AccessDevices\AccessDeviceResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageAccessDevices extends ManageRecords
{
    protected static string $resource = AccessDeviceResource::class;

    /**
     * Paramètres à saisir sur la pointeuse pour qu'elle se connecte au serveur.
     */
    public function getSubheading(): string
    {
        $url = parse_url((string) config('app.url'));
        $host = $url['host'] ?? 'adresse du serveur';
        $port = $url['port'] ?? (($url['scheme'] ?? 'http') === 'https' ? 443 : 80);

        return "Sur la pointeuse : Menu › Communication › Serveur Cloud (ADMS) — adresse {$host}, port {$port}, nom de domaine désactivé. "
            .'Elle apparaît ici dès sa première connexion : il suffit alors de l\'activer.';
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
