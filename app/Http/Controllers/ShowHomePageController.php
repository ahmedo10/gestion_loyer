<?php

namespace App\Http\Controllers;

use App\Enums\RoomStatus;
use App\Models\Room;
use App\Models\Student;
use App\Support\FoyerProfile;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Site public du foyer (landing page), alimenté par la page « Identité du foyer » et par les chambres.
 */
class ShowHomePageController extends Controller
{
    public function __invoke(): View|RedirectResponse
    {
        if (! FoyerProfile::enabled('site_enabled')) {
            return redirect(Student::spaceIsOpen() ? '/etudiant' : '/admin');
        }

        $rooms = Room::query()->withOccupancy()->where('status', RoomStatus::Available)->get();

        return view('site.home', [
            'name' => FoyerProfile::name(),
            'value' => fn (string $field): string => FoyerProfile::value($field),
            'logoUrl' => FoyerProfile::logoUrl(),
            'heroImageUrl' => FoyerProfile::mediaUrl(FoyerProfile::value('site_hero_image')),
            'galleryUrls' => collect(FoyerProfile::galleryPaths())->map(fn (string $path): ?string => FoyerProfile::mediaUrl($path))->filter()->values(),
            'about' => collect(preg_split('/\R+/', FoyerProfile::value('site_about')))->map(fn (string $line): string => trim($line))->filter()->values(),
            'services' => FoyerProfile::services(),
            'roomTypes' => $this->roomTypes($rooms),
            'stats' => [
                'rooms' => $rooms->count(),
                'beds' => (int) $rooms->sum('beds_in_service'),
                'free' => (int) $rooms->sum(fn (Room $room): int => max(0, $room->beds_in_service - $room->beds_occupied)),
            ],
            'address' => FoyerProfile::fullAddress(),
            'showPrices' => FoyerProfile::enabled('site_show_prices'),
            'showAvailability' => FoyerProfile::enabled('site_show_availability'),
            'whatsappUrl' => ($digits = preg_replace('/\D+/', '', FoyerProfile::value('site_whatsapp'))) ? 'https://wa.me/'.$digits : null,
            'studentSpaceOpen' => Student::spaceIsOpen(),
            'primaryColor' => preg_match('/^#[0-9a-fA-F]{6}$/', FoyerProfile::value('site_primary_color')) ? FoyerProfile::value('site_primary_color') : '#9f1239',
        ]);
    }

    /**
     * Chambres regroupées par nombre de lits : nombre de chambres, loyer le plus bas et places libres.
     *
     * @param  Collection<int, Room>  $rooms
     * @return Collection<int, array{label: string, capacity: int, rooms: int, from: string, free: int}>
     */
    private function roomTypes(Collection $rooms): Collection
    {
        return $rooms
            ->groupBy('capacity')
            ->sortKeys()
            ->map(fn (Collection $group, int $capacity): array => [
                'label' => match ($capacity) {
                    1 => 'Chambre individuelle',
                    2 => 'Chambre double',
                    3 => 'Chambre triple',
                    4 => 'Chambre quadruple',
                    default => "Chambre de {$capacity} lits",
                },
                'capacity' => $capacity,
                'rooms' => $group->count(),
                'from' => Money::format($group->min(fn (Room $room): float => (float) $room->monthly_fee)),
                'free' => (int) $group->sum(fn (Room $room): int => max(0, $room->beds_in_service - $room->beds_occupied)),
            ])
            ->values();
    }
}
