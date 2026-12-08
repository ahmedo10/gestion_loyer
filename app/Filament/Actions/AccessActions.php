<?php

namespace App\Filament\Actions;

use App\Actions\Access\AssignAccessIdentity;
use App\Exceptions\AccessRuleException;
use App\Models\AccessDevice;
use App\Models\AccessIdentity;
use App\Models\Student;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;

/**
 * Actions Filament du contrôle d'accès, partagées entre la page Autorisations et la fiche résident.
 */
class AccessActions
{
    /**
     * Dernier rapport de l'agent Smart PSS : résultat du passage et badges lus sur le contrôleur,
     * chacun rattaché au résident que l'agent y a écrit.
     *
     * @param  Closure(?Model): ?AccessDevice  $resolveDevice
     */
    public static function lastAgentReport(Closure $resolveDevice, string $name = 'lastReport'): Action
    {
        return Action::make($name)
            ->label('Dernier retour')
            ->icon('heroicon-o-clipboard-document-check')
            ->color('gray')
            ->visible(fn (?Model $record): bool => $resolveDevice($record)?->last_report_at !== null)
            ->modalHeading(fn (?Model $record): string => 'Dernier retour de l\'agent Smart PSS — '.$resolveDevice($record)?->last_report_at?->format('d/m/Y à H:i'))
            ->modalWidth(Width::FourExtraLarge)
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Fermer')
            ->modalContent(function (?Model $record) use ($resolveDevice): View {
                $device = $resolveDevice($record);
                $report = $device->last_report ?? [];
                // Un badge appartient à un résident par son numéro, ou par l'ID utilisateur Smart PSS égal à son PIN
                $cards = collect($report['cards'] ?? [])
                    ->map(fn (array $card): array => [...$card, 'pin' => $card['pin'] ?? $card['user_id'] ?? null]);
                $identities = AccessIdentity::query()
                    ->with('holder')
                    ->whereIn('pin', $cards->pluck('pin')->filter()->unique())
                    ->get()
                    ->keyBy('pin');

                return view('filament.access.agent-report', [
                    'device' => $device,
                    'report' => $report,
                    'cards' => $cards
                        ->map(fn (array $card): array => [
                            ...$card,
                            'resident' => isset($card['pin']) ? $identities->get($card['pin'])?->holder?->full_name : null,
                        ])
                        ->sortBy(fn (array $card): string => ($card['resident'] === null ? '1' : '0').$card['card_no'])
                        ->values(),
                ]);
            });
    }

    /**
     * Passerelle Smart PSS ayant envoyé le rapport le plus récent.
     */
    public static function latestReportingGateway(): ?AccessDevice
    {
        return AccessDevice::query()->whereNotNull('last_report_at')->latest('last_report_at')->first();
    }

    /**
     * Attribuer ou modifier l'ID pointeuse (PIN) et le n° de badge d'un résident.
     *
     * @param  Closure(Model): Student  $resolveStudent
     */
    public static function assignIdentity(Closure $resolveStudent, string $name = 'identity'): Action
    {
        return Action::make($name)
            ->label(fn (Model $record): string => $resolveStudent($record)->accessIdentity ? 'ID et badge' : 'Attribuer un ID et un badge')
            ->icon('heroicon-o-finger-print')
            ->color('gray')
            ->modalHeading(fn (Model $record): string => 'ID pointeuse et badge de '.$resolveStudent($record)->full_name)
            ->modalDescription('Saisissez le même ID sur la pointeuse lors de l\'enregistrement de l\'empreinte ou du visage. Pour le badge, cliquez dans le champ puis passez la carte sur le lecteur USB.')
            ->authorize(fn (): bool => auth()->user()->can('create', AccessIdentity::class))
            ->fillForm(fn (Model $record): array => [
                'pin' => $resolveStudent($record)->accessIdentity?->pin ?? AccessIdentity::nextPin(),
                'card_number' => $resolveStudent($record)->accessIdentity?->card_number,
            ])
            ->schema([
                TextInput::make('pin')->label('ID pointeuse')->required()->maxLength(9),
                TextInput::make('card_number')
                    ->label('N° de badge (RFID)')
                    ->helperText('Chiffres et lettres, 4 caractères minimum : le numéro lu par le lecteur USB (ex. 0028405250) ou le numéro hexadécimal affiché par Smart PSS (ex. 00B57F16).')
                    ->minLength(4)
                    ->maxLength(20)
                    ->regex('/^[0-9A-Za-z]+$/')
                    ->validationMessages(['regex' => 'Le badge ne contient que des chiffres et des lettres, sans espace.'])
                    ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? strtoupper(trim($state)) : null),
            ])
            ->action(function (array $data, Model $record, Action $action) use ($resolveStudent): void {
                try {
                    app(AssignAccessIdentity::class)->handle($resolveStudent($record), $data['pin'], $data['card_number'] ?? null);
                } catch (AccessRuleException $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->send();
                    $action->halt();
                }

                Notification::make()->success()->title('ID pointeuse enregistré.')->send();
            });
    }
}
