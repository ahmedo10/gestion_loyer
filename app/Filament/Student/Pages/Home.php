<?php

namespace App\Filament\Student\Pages;

use App\Actions\Housing\CancelStayRequest;
use App\Actions\Housing\RequestStay;
use App\Enums\StayStatus;
use App\Exceptions\HousingRuleException;
use App\Filament\Student\UnpaidNotice;
use App\Models\Setting;
use App\Models\Stay;
use App\Models\Student;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Panel;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;

/**
 * Accueil du résident : son hébergement actuel ou sa demande, et l'historique.
 */
class Home extends Page
{
    protected static string $routePath = '/';

    protected static ?int $navigationSort = -2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    protected static ?string $navigationLabel = 'Mon hébergement';

    protected static ?string $title = 'Mon hébergement';

    public static function getRoutePath(Panel $panel): string
    {
        return static::$routePath;
    }

    private function student(): Student
    {
        return auth('student')->user();
    }

    private function openStay(): ?Stay
    {
        return Stay::query()
            ->whereBelongsTo($this->student())
            ->whereIn('status', [StayStatus::Pending, StayStatus::Active])
            ->with('bed.room.building')
            ->first();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('requestStay')
                ->label('Demander un hébergement')
                ->icon('heroicon-o-paper-airplane')
                ->visible(fn (): bool => $this->openStay() === null)
                ->modalHeading('Demande d\'hébergement')
                ->modalDescription('L\'administration du foyer vous attribuera un lit et vous confirmera votre installation.')
                ->modalSubmitActionLabel('Envoyer la demande')
                ->schema([
                    DatePicker::make('start_date')
                        ->label('Arrivée souhaitée')
                        ->minDate(today())
                        ->default(today())
                        ->required(),
                    DatePicker::make('planned_end_date')
                        ->label('Départ prévu')
                        ->after('start_date'),
                    Toggle::make('with_meals')
                        ->label('Avec restauration')
                        ->helperText('Supplément mensuel : '.Money::format(Setting::valueOf('meal_monthly_fee'))),
                    Textarea::make('notes')
                        ->label('Message à l\'administration')
                        ->placeholder('Préférences, contraintes particulières…')
                        ->maxLength(1000),
                ])
                ->action(function (array $data, Action $action): void {
                    try {
                        app(RequestStay::class)->handle(
                            $this->student(),
                            Carbon::parse($data['start_date']),
                            filled($data['planned_end_date']) ? Carbon::parse($data['planned_end_date']) : null,
                            (bool) $data['with_meals'],
                            $data['notes'] ?? null,
                        );
                    } catch (HousingRuleException $exception) {
                        Notification::make()->danger()->title($exception->getMessage())->send();
                        $action->halt();
                    }
                    Notification::make()->success()->title('Votre demande a été envoyée.')->send();
                }),
            Action::make('cancelRequest')
                ->label('Annuler ma demande')
                ->color('danger')
                ->icon('heroicon-o-x-mark')
                ->requiresConfirmation()
                ->visible(fn (): bool => $this->openStay()?->status === StayStatus::Pending)
                ->action(function (): void {
                    app(CancelStayRequest::class)->handle($this->openStay());
                    Notification::make()->success()->title('Demande annulée.')->send();
                }),
        ];
    }

    public function content(Schema $schema): Schema
    {
        $stay = $this->openStay();

        return $schema->components([
            UnpaidNotice::make($this->student()),
            match ($stay?->status) {
                StayStatus::Active => $this->activeStaySection($stay),
                StayStatus::Pending => Section::make('Demande en cours de traitement')
                    ->icon('heroicon-o-clock')
                    ->iconColor('warning')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('requested_at')->label('Envoyée le')->state($stay->created_at->format('d/m/Y')),
                        TextEntry::make('start')->label('Arrivée souhaitée')->state($stay->start_date->format('d/m/Y')),
                        TextEntry::make('meals')->label('Restauration')->state($stay->with_meals ? 'Oui' : 'Non'),
                    ]),
                default => Section::make('Vous n\'êtes pas hébergé(e) actuellement')
                    ->icon('heroicon-o-home')
                    ->schema([
                        Text::make('Utilisez le bouton « Demander un hébergement » pour déposer une demande auprès du foyer.'),
                    ]),
            },
        ]);
    }

    private function activeStaySection(Stay $stay): Section
    {
        return Section::make('Votre chambre')
            ->icon('heroicon-o-key')
            ->iconColor('success')
            ->columns(3)
            ->schema([
                TextEntry::make('building')->label('Bâtiment')->state($stay->bed->room->building->name),
                TextEntry::make('room')->label('Chambre')->state($stay->bed->room->number.' · '.$stay->bed->room->floorLabel()),
                TextEntry::make('bed')->label('Lit')->state($stay->bed->label),
                TextEntry::make('since')->label('Depuis le')->state($stay->start_date->format('d/m/Y')),
                TextEntry::make('until')->label('Départ prévu')->state($stay->planned_end_date?->format('d/m/Y') ?? '—'),
                TextEntry::make('fee')->label('Loyer mensuel')->state(Money::format($stay->monthly_fee)),
            ]);
    }
}
