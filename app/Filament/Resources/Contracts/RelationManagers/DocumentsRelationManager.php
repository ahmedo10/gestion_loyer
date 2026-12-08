<?php

namespace App\Filament\Resources\Contracts\RelationManagers;

use App\Enums\ContractDocumentKind;
use App\Models\ActivityLog;
use App\Models\ContractDocument;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Pièces du dossier : scan du contrat signé et légalisé, CIN, état des lieux, quittance d'enregistrement…
 * Les fichiers sont privés et s'ouvrent par un lien temporaire.
 */
class DocumentsRelationManager extends RelationManager
{
    protected static string $relationship = 'documents';

    protected static ?string $title = 'Documents';

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        $count = $ownerRecord->documents()->count();

        return $count > 0 ? (string) $count : null;
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('kind')
                    ->label('Type de document')
                    ->options(ContractDocumentKind::class)
                    ->default(ContractDocumentKind::SignedContract)
                    ->live()
                    ->afterStateUpdated(function (mixed $state, Set $set, Get $get): void {
                        $kind = $state instanceof ContractDocumentKind ? $state : ContractDocumentKind::tryFrom((string) $state);
                        if ($kind && blank($get('title'))) {
                            $set('title', $kind->getLabel());
                        }
                    })
                    ->required(),
                TextInput::make('title')
                    ->label('Intitulé')
                    ->default(ContractDocumentKind::SignedContract->getLabel())
                    ->required()
                    ->maxLength(150),
                FileUpload::make('path')
                    ->label('Fichier')
                    ->helperText('PDF ou photo, 10 Mo maximum.')
                    ->disk(ContractDocument::DISK)
                    ->directory(fn (): string => ContractDocument::DIRECTORY.'/'.$this->getOwnerRecord()->getKey())
                    ->visibility('private')
                    ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp'])
                    ->maxSize(10240)
                    ->required()
                    ->columnSpanFull(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('kind')->label('Type')->icon(fn (ContractDocument $record): string => $record->kind->getIcon()),
                TextColumn::make('title')->label('Intitulé')->weight('bold'),
                TextColumn::make('created_at')
                    ->label('Ajouté le')
                    ->dateTime('d/m/Y H:i')
                    ->description(fn (ContractDocument $record): ?string => $record->uploader ? 'par '.$record->uploader->name : null),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Ajouter un document')
                    ->icon('heroicon-o-arrow-up-tray')
                    ->modalHeading('Ajouter un document')
                    ->mutateDataUsing(fn (array $data): array => [...$data, 'uploaded_by' => auth()->id()])
                    ->after(fn (ContractDocument $record) => ActivityLog::record('contract.document', $this->getOwnerRecord(), ['document' => $record->title])),
            ])
            ->recordActions([
                Action::make('open')
                    ->label('Ouvrir')
                    ->icon('heroicon-o-eye')
                    ->color('gray')
                    ->url(fn (ContractDocument $record): string => $record->temporaryUrl(), shouldOpenInNewTab: true),
                DeleteAction::make()->authorize(fn (): bool => auth()->user()->can('update', $this->getOwnerRecord())),
            ]);
    }
}
