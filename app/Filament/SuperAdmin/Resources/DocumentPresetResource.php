<?php

namespace App\Filament\SuperAdmin\Resources;

use App\Filament\SuperAdmin\Resources\DocumentPresetResource\Pages\ManageDocumentPresets;
use App\Models\DocumentPreset;
use App\Models\DocumentTemplate;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;

class DocumentPresetResource extends Resource
{
    protected static ?string $model = DocumentPreset::class;
    protected static ?string $navigationIcon = 'heroicon-o-document-duplicate';
    protected static ?string $navigationGroup = 'Sistema';
    protected static ?string $modelLabel = 'Modelo global';
    protected static ?string $pluralModelLabel = 'Modelos globais';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isSuperAdmin();
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('code')->label('Código')->alphaDash()->maxLength(80)->required(),
            Forms\Components\TextInput::make('version')->label('Versão')->integer()->minValue(1)->default(1)->required()
                ->unique(ignoreRecord: true, modifyRuleUsing: fn ($rule, Forms\Get $get) => $rule->where('code', $get('code'))),
            Forms\Components\TextInput::make('name')->label('Nome')->maxLength(150)->required(),
            Forms\Components\TextInput::make('category')->label('Categoria')->maxLength(80)->required(),
            Forms\Components\Select::make('type_key')->label('Tipo documental')->options(fn () => array_map(
                fn (array $definition) => $definition['label'], DocumentTemplate::getSystemTemplateDefinitions(),
            ))->searchable()->required()->live()->afterStateUpdated(function (Forms\Set $set): void {
                $set('configuration.visible_sections', []);
                $set('configuration.visible_columns', []);
            }),
            Forms\Components\Textarea::make('description')->label('Descrição pública')->maxLength(500)
                ->helperText('Use somente textos genéricos, sem dados de organizações.')->columnSpanFull(),
            Forms\Components\Select::make('configuration.paper_size')->label('Papel')->options(DocumentTemplate::PAPER_SIZES),
            Forms\Components\Select::make('configuration.paper_orientation')->label('Orientação')->options(DocumentTemplate::PAPER_ORIENTATIONS),
            Forms\Components\Select::make('configuration.color_theme')->label('Cores')->options(DocumentTemplate::COLOR_THEMES),
            Forms\Components\Select::make('configuration.table_scale')->label('Escala da tabela')->options([70 => '70%', 80 => '80%', 90 => '90%', 100 => '100%']),
            Forms\Components\Select::make('configuration.visible_sections')->label('Seções')->multiple()->options(
                fn (Forms\Get $get): array => DocumentTemplate::getSystemTemplateDefinitions()[$get('type_key')]['sections'] ?? [],
            ),
            Forms\Components\Select::make('configuration.visible_columns')->label('Colunas')->multiple()->options(
                fn (Forms\Get $get): array => DocumentTemplate::getSystemTemplateDefinitions()[$get('type_key')]['columns'] ?? [],
            ),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            Tables\Columns\TextColumn::make('name')->label('Modelo')->searchable(),
            Tables\Columns\TextColumn::make('category')->label('Categoria')->searchable(),
            Tables\Columns\TextColumn::make('version')->label('Versão')->sortable(),
            Tables\Columns\TextColumn::make('state')->label('Estado')->getStateUsing(fn (DocumentPreset $record) => match (true) {
                $record->retired_at !== null => 'Descontinuado',
                $record->published_at !== null => 'Publicado',
                default => 'Rascunho',
            })->badge(),
        ])->actions([
            Tables\Actions\EditAction::make()->visible(fn (DocumentPreset $record) => ! $record->published_at)
                ->using(fn (DocumentPreset $record, array $data): DocumentPreset => DB::transaction(function () use ($record, $data): DocumentPreset {
                    $locked = DocumentPreset::query()->lockForUpdate()->findOrFail($record->id);
                    $locked->update($data);

                    return $locked;
                })),
            Tables\Actions\Action::make('publish')->label('Publicar')->requiresConfirmation()
                ->visible(fn (DocumentPreset $record) => ! $record->published_at)
                ->action(fn (DocumentPreset $record) => self::changePublication($record, false)),
            Tables\Actions\Action::make('retire')->label('Descontinuar')->requiresConfirmation()
                ->visible(fn (DocumentPreset $record) => $record->published_at && ! $record->retired_at)
                ->action(fn (DocumentPreset $record) => self::changePublication($record, true)),
            Tables\Actions\Action::make('draft')->label('Nova versão')->requiresConfirmation()
                ->visible(fn (DocumentPreset $record) => (bool) $record->published_at)
                ->action(function (DocumentPreset $record): void {
                    DB::transaction(function () use ($record): void {
                        $versions = DocumentPreset::query()->where('code', $record->code)->lockForUpdate()->get();
                        $draft = $record->replicate(['published_at', 'retired_at']);
                        $draft->version = $versions->max('version') + 1;
                        $draft->created_by = auth()->id();
                        $draft->save();
                        activity()->performedOn($draft)->causedBy(auth()->user())->log('Versão de modelo global criada');
                    });
                }),
        ])->defaultSort('id', 'desc');
    }

    private static function changePublication(DocumentPreset $record, bool $retire): void
    {
        abort_unless(self::canAccess(), 403);
        DB::transaction(function () use ($record, $retire): void {
            $locked = DocumentPreset::query()->lockForUpdate()->findOrFail($record->id);
            if ($retire ? $locked->published_at && ! $locked->retired_at : ! $locked->published_at) {
                $locked->forceFill([$retire ? 'retired_at' : 'published_at' => now()])->save();
                activity()->performedOn($locked)->causedBy(auth()->user())->log($retire ? 'Modelo global descontinuado' : 'Modelo global publicado');
            }
        });
    }

    public static function getPages(): array
    {
        return ['index' => ManageDocumentPresets::route('/')];
    }
}
