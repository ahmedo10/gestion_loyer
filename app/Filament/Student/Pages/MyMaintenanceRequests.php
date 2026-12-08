<?php

namespace App\Filament\Student\Pages;

use App\Actions\Maintenance\ReportIssue;
use App\Enums\MaintenanceCategory;
use App\Enums\MaintenancePriority;
use App\Exceptions\MaintenanceRuleException;
use App\Models\MaintenanceRequest;
use App\Models\Student;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;

/**
 * Pannes signalées par le résident dans sa chambre, et leur suivi par le foyer.
 */
class MyMaintenanceRequests extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWrenchScrewdriver;

    protected static ?int $navigationSort = 20;

    protected static ?string $navigationLabel = 'Mes signalements';

    protected static ?string $title = 'Mes signalements';

    protected static ?string $slug = 'signalements';

    private function student(): Student
    {
        return auth('student')->user();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('reportIssue')
                ->label('Signaler un problème')
                ->icon('heroicon-o-exclamation-triangle')
                ->visible(fn (): bool => $this->student()->activeStay()->exists())
                ->modalHeading('Signaler un problème dans ma chambre')
                ->modalDescription('Le foyer est prévenu immédiatement. Vous suivez le traitement sur cette page.')
                ->modalSubmitActionLabel('Envoyer')
                ->schema([
                    Select::make('category')
                        ->label('Type de problème')
                        ->options(MaintenanceCategory::class)
                        ->required(),
                    TextInput::make('title')
                        ->label('En quelques mots')
                        ->placeholder('Le robinet de la douche fuit')
                        ->required()
                        ->maxLength(150),
                    Textarea::make('description')
                        ->label('Détails')
                        ->placeholder('Depuis quand, où exactement…')
                        ->rows(3)
                        ->maxLength(1000),
                    Toggle::make('urgent')
                        ->label('C\'est urgent')
                        ->helperText('Fuite d\'eau importante, plus d\'électricité, porte qui ne ferme plus…'),
                ])
                ->action(function (array $data, Action $action): void {
                    try {
                        app(ReportIssue::class)->handle([
                            'category' => $data['category'],
                            'title' => $data['title'],
                            'description' => $data['description'] ?? null,
                            'priority' => ($data['urgent'] ?? false) ? MaintenancePriority::Urgent : MaintenancePriority::Normal,
                        ], $this->student());
                    } catch (MaintenanceRuleException $exception) {
                        Notification::make()->danger()->title($exception->getMessage())->send();
                        $action->halt();
                    }

                    Notification::make()->success()->title('Votre signalement a été envoyé.')->send();
                }),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => MaintenanceRequest::query()->whereBelongsTo($this->student()))
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('Aucun signalement')
            ->emptyStateDescription('Un problème dans votre chambre ? Utilisez le bouton « Signaler un problème ».')
            ->emptyStateIcon('heroicon-o-wrench-screwdriver')
            ->columns([
                TextColumn::make('created_at')->label('Envoyé le')->date('d/m/Y'),
                TextColumn::make('title')
                    ->label('Problème')
                    ->description(fn (MaintenanceRequest $record): ?string => $record->description)
                    ->wrap(),
                TextColumn::make('category')->label('Type')->badge()->color('gray'),
                TextColumn::make('status')->label('Suivi')->badge(),
                TextColumn::make('resolution_note')
                    ->label('Réponse du foyer')
                    ->description(fn (MaintenanceRequest $record): ?string => $record->resolved_at?->format('d/m/Y'))
                    ->placeholder('—')
                    ->wrap(),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedTable::make(),
        ]);
    }
}
