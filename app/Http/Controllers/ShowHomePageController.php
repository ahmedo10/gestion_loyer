<?php

namespace App\Http\Controllers;

use App\Enums\LeaseKind;
use App\Models\Property;
use App\Support\BusinessProfile;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Site public (landing page), alimenté par la page « Identité » et par les biens proposés à la location.
 */
class ShowHomePageController extends Controller
{
    public function __invoke(): View|RedirectResponse
    {
        if (! BusinessProfile::enabled('site_enabled')) {
            return redirect('/admin');
        }

        $properties = Property::query()->with('building')->available()->orderBy('type')->orderBy('reference')->get();

        $freeIds = Property::query()
            ->available()
            ->freeBetween(today(), today()->addDay())
            ->pluck('id')
            ->all();

        $cards = $properties->map(fn (Property $property): array => $this->card($property, in_array($property->id, $freeIds, true)));

        return view('site.home', [
            'mainCity' => $cards->pluck('city')->filter()->countBy()->sortDesc()->keys()->first(),
            'offersShortTerm' => $cards->contains('shortTerm', true),
            'name' => BusinessProfile::name(),
            'value' => fn (string $field): string => BusinessProfile::value($field),
            'logoUrl' => BusinessProfile::logoUrl(),
            'heroImageUrl' => BusinessProfile::mediaUrl(BusinessProfile::value('site_hero_image')),
            'galleryUrls' => collect(BusinessProfile::galleryPaths())->map(fn (string $path): ?string => BusinessProfile::mediaUrl($path))->filter()->values(),
            'about' => collect(preg_split('/\R+/', BusinessProfile::value('site_about')))->map(fn (string $line): string => trim($line))->filter()->values(),
            'services' => array_map(fn (array $service): array => [
                ...$service,
                'imageUrl' => is_string($service['image'] ?? null) ? BusinessProfile::mediaUrl($service['image']) : null,
            ], BusinessProfile::services()),
            'properties' => $cards,
            'propertyTypes' => $this->propertyTypes($cards),
            'stats' => [
                'properties' => $cards->count(),
                'types' => $cards->pluck('type')->unique()->count(),
                'free' => $cards->where('free', true)->count(),
            ],
            'address' => BusinessProfile::fullAddress(),
            'showPrices' => BusinessProfile::enabled('site_show_prices'),
            'showAvailability' => BusinessProfile::enabled('site_show_availability'),
            'whatsappUrl' => ($digits = preg_replace('/\D+/', '', BusinessProfile::value('site_whatsapp'))) ? 'https://wa.me/'.$digits : null,
            'primaryColor' => preg_match('/^#[0-9a-fA-F]{6}$/', BusinessProfile::value('site_primary_color')) ? BusinessProfile::value('site_primary_color') : '#1d4ed8',
        ]);
    }

    /**
     * Fiche publique d'un bien : uniquement des informations destinées aux visiteurs.
     *
     * @return array{type: string, typeLabel: string, name: string, city: ?string, details: list<string>, prices: list<string>, photoUrl: ?string, free: bool, shortTerm: bool}
     */
    private function card(Property $property, bool $isFree): array
    {
        $details = array_values(array_filter([
            $property->area ? rtrim(rtrim(number_format((float) $property->area, 2, ',', ' '), '0'), ',').' m²' : null,
            $property->rooms_count ? $property->rooms_count.' pièce(s)' : null,
            $property->type->isRealEstate() ? ($property->furnished ? 'Meublé' : 'Non meublé') : null,
            $property->floorLabel(),
        ]));

        $prices = [];

        foreach (LeaseKind::cases() as $kind) {
            $rate = (float) $property->rateFor($kind);

            if ($property->rental_mode->allows($kind) && $rate > 0) {
                $prices[] = Money::format($rate).' '.$kind->rateUnit();
            }
        }

        return [
            'type' => $property->type->value,
            'typeLabel' => $property->type->getLabel(),
            'name' => $property->name,
            'city' => $property->city ?: $property->building?->city,
            'details' => $details,
            'prices' => $prices,
            'photoUrl' => BusinessProfile::mediaUrl($property->photo_path),
            'free' => $isFree,
            'shortTerm' => $property->rental_mode->allows(LeaseKind::ShortTerm),
        ];
    }

    /**
     * Biens regroupés par type : nombre de biens et nombre de biens libres aujourd'hui.
     *
     * @param  Collection<int, array{type: string, typeLabel: string, free: bool}>  $cards
     * @return Collection<int, array{type: string, label: string, count: int, free: int}>
     */
    private function propertyTypes(Collection $cards): Collection
    {
        return $cards
            ->groupBy('type')
            ->map(fn (Collection $group, string $type): array => [
                'type' => $type,
                'label' => $group->first()['typeLabel'],
                'count' => $group->count(),
                'free' => $group->where('free', true)->count(),
            ])
            ->values();
    }
}
