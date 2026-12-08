<?php

namespace App\Filament\Resources\AccessLogs\Pages;

use App\Actions\Access\RecordManualAccess;
use App\Enums\AccessDirection;
use App\Enums\StudentStatus;
use App\Exceptions\AccessRuleException;
use App\Filament\Resources\AccessLogs\AccessLogResource;
use App\Models\AccessLog;
use App\Models\Student;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class ManageAccessLogs extends ManageRecords
{
    protected static string $resource = AccessLogResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('recordManual')
                ->label('Noter un passage')
                ->icon('heroicon-o-pencil-square')
                ->modalHeading('Noter un passage à la main')
                ->modalDescription('Pointeuse en panne, badge oublié… Le passage est marqué comme saisi par vous.')
                ->modalSubmitActionLabel('Enregistrer')
                ->authorize(fn (): bool => auth()->user()->can('create', AccessLog::class))
                ->schema([
                    Select::make('student_id')
                        ->label('Résident')
                        ->searchable()
                        ->getSearchResultsUsing(fn (string $search): array => Student::query()
                            ->where('status', StudentStatus::Active)
                            ->where(fn (Builder $q) => $q->where('first_name', 'like', "%{$search}%")->orWhere('last_name', 'like', "%{$search}%"))
                            ->orderBy('last_name')->limit(20)->get()
                            ->mapWithKeys(fn (Student $student): array => [$student->id => $student->full_name])->all())
                        ->getOptionLabelUsing(fn ($value): ?string => Student::find($value)?->full_name)
                        ->required(),
                    ToggleButtons::make('direction')
                        ->label('Sens')
                        ->options([AccessDirection::In->value => 'Entrée', AccessDirection::Out->value => 'Sortie'])
                        ->default(AccessDirection::In->value)
                        ->inline()
                        ->required(),
                    DateTimePicker::make('occurred_at')
                        ->label('Heure')
                        ->default(now())
                        ->maxDate(now())
                        ->seconds(false)
                        ->required(),
                ])
                ->action(function (array $data, Action $action): void {
                    try {
                        app(RecordManualAccess::class)->handle(
                            Student::findOrFail($data['student_id']),
                            AccessDirection::from($data['direction']),
                            Carbon::parse($data['occurred_at']),
                        );
                    } catch (AccessRuleException $exception) {
                        Notification::make()->danger()->title($exception->getMessage())->send();
                        $action->halt();
                    }

                    Notification::make()->success()->title('Passage enregistré.')->send();
                }),
        ];
    }

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        return [
            'today' => Tab::make('Aujourd\'hui')
                ->badge(AccessLog::query()->whereDate('occurred_at', today())->count())
                ->modifyQueryUsing(fn (Builder $query) => $query->whereDate('occurred_at', today())),
            'curfew' => Tab::make('Retours après le couvre-feu')
                ->badge(AccessLog::query()->afterCurfew()->where('occurred_at', '>=', now()->subDays(7))->count())
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query) => $query->afterCurfew()),
            'manual' => Tab::make('Saisies manuelles')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('source', 'manual')),
            'all' => Tab::make('Tous'),
        ];
    }
}
