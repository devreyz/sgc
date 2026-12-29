<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PriceTableResource\Pages;
use App\Filament\Resources\PriceTableResource\RelationManagers;
use App\Filament\Traits\TenantScoped;
use App\Models\PriceTable;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;

class PriceTableResource extends Resource
{
    use TenantScoped;

    protected static ?string $model = PriceTable::class;

    protected static ?string $navigationIcon = 'heroicon-o-tag';

    protected static ?string $navigationGroup = 'Cadastros';

    protected static ?string $modelLabel = 'Tabela de Preços';

    protected static ?string $pluralModelLabel = 'Tabelas de Preços';

    protected static ?int $navigationSort = 3;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Identificação')
                ->schema([
                    Forms\Components\TextInput::make('name')
                        ->label('Nome da Tabela')
                        ->required()
                        ->placeholder('Ex: Tabela PNAE Municipal 2026')
                        ->columnSpan(2),

                    Forms\Components\TextInput::make('code')
                        ->label('Código')
                        ->placeholder('Ex: PNAE-2026')
                        ->helperText('Código interno para identificação rápida'),

                    Forms\Components\TextInput::make('year')
                        ->label('Ano de Referência')
                        ->numeric()
                        ->default(now()->year),

                    Forms\Components\DatePicker::make('valid_from')
                        ->label('Vigência Início')
                        ->displayFormat('d/m/Y'),

                    Forms\Components\DatePicker::make('valid_until')
                        ->label('Vigência Fim')
                        ->displayFormat('d/m/Y'),

                    Forms\Components\Placeholder::make('publication_status')
                        ->label('Situação')
                        ->content(fn (?PriceTable $record) => ! $record ? 'Rascunho' : ($record->superseded_at ? 'Substituída (somente leitura)' : ($record->isLockedByContract() ? 'Publicada · Fixada em contrato (somente leitura)' : ($record->published_at ? 'Publicada (edição direta liberada)' : 'Rascunho')))),

                    Forms\Components\Textarea::make('notes')
                        ->label('Observações')
                        ->rows(2)
                        ->columnSpanFull(),
                ])
                ->columns(2),
        ])->disabled(fn (?PriceTable $record): bool => (bool) ($record && ! $record->isEditable()));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordUrl(fn (PriceTable $record): string => $record->isEditable()
                ? static::getUrl('edit', ['record' => $record])
                : static::getUrl('manage-items', ['record' => $record]))
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('Tabela')
                    ->searchable()
                    ->sortable()
                    ->weight('semibold'),

                Tables\Columns\TextColumn::make('code')
                    ->label('Código')
                    ->placeholder('—')
                    ->toggleable(),

                Tables\Columns\TextColumn::make('year')
                    ->label('Ano')
                    ->sortable(),

                Tables\Columns\TextColumn::make('items_count')
                    ->label('Produtos')
                    ->counts('items')
                    ->sortable(),

                Tables\Columns\TextColumn::make('clients_count')
                    ->label('Clientes')
                    ->counts('clients')
                    ->sortable(),

                Tables\Columns\TextColumn::make('valid_from')
                    ->label('Vigência Início')
                    ->date('d/m/Y')
                    ->placeholder('—'),

                Tables\Columns\TextColumn::make('valid_until')
                    ->label('Vigência Fim')
                    ->date('d/m/Y')
                    ->placeholder('—'),

                Tables\Columns\IconColumn::make('active')
                    ->label('Ativa')
                    ->boolean(),

                Tables\Columns\IconColumn::make('is_pdv_default')
                    ->label('Padrão PDV')
                    ->boolean(),

                Tables\Columns\TextColumn::make('updated_at')
                    ->label('Atualizado')
                    ->since()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('active')->label('Ativa'),
                Tables\Filters\SelectFilter::make('year')
                    ->label('Ano')
                    ->options(fn () => PriceTable::where('tenant_id', session('tenant_id'))
                        ->whereNotNull('year')
                        ->distinct()
                        ->pluck('year', 'year')
                        ->toArray()),
            ])
            ->actions([
                Tables\Actions\Action::make('set_pdv_default')
                    ->label('Definir como padrão do PDV')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (PriceTable $record) => static::canEdit($record) && $record->published_at && $record->isEffectiveOn(today()->toDateString()) && ! $record->is_pdv_default)
                    ->requiresConfirmation()
                    ->action(function (PriceTable $record) {
                        \Illuminate\Support\Facades\Gate::authorize('update', $record);
                        PriceTable::setPdvDefault((int) $record->tenant_id, (int) $record->id);
                    }),
                Tables\Actions\Action::make('manage_items')
                    ->label('Preços')
                    ->icon('heroicon-o-table-cells')
                    ->color('primary')
                    ->url(fn (PriceTable $record) => static::getUrl('manage-items', ['record' => $record])),
                Tables\Actions\EditAction::make()->visible(fn (PriceTable $record) => $record->isEditable()),
                Tables\Actions\Action::make('publish')->label('Publicar')->requiresConfirmation()
                    ->visible(fn (PriceTable $record) => static::canEdit($record) && ! $record->published_at)
                    ->action(function (PriceTable $record) {
                        \Illuminate\Support\Facades\Gate::authorize('update', $record);
                        if ($record->predecessor_id) \Illuminate\Support\Facades\Gate::authorize('update', PriceTable::where('tenant_id', $record->tenant_id)->findOrFail($record->predecessor_id));
                        app(\App\Services\PriceTablePublication::class)->publish($record);
                    }),
                Tables\Actions\Action::make('revise')->label('Criar revisão')->requiresConfirmation()
                    ->visible(fn (PriceTable $record) => $record->published_at && ! $record->superseded_at && static::canEdit($record) && static::canCreate())
                    ->action(function (PriceTable $record) {
                        \Illuminate\Support\Facades\Gate::authorize('update', $record);
                        \Illuminate\Support\Facades\Gate::authorize('create', PriceTable::class);
                        return redirect(static::getUrl('manage-items', ['record' => $record->revisionForEditing(auth()->id())]));
                    }),
                Tables\Actions\Action::make('duplicate')
                    ->label('Duplicar')
                    ->icon('heroicon-o-document-duplicate')
                    ->visible(fn (PriceTable $record) => static::canView($record) && static::canCreate())
                    ->requiresConfirmation()
                    ->modalDescription('A cópia começa inativa e pode ser editada separadamente.')
                    ->action(function (PriceTable $record) {
                        \Illuminate\Support\Facades\Gate::authorize('view', $record);
                        \Illuminate\Support\Facades\Gate::authorize('create', PriceTable::class);
                        $copy = $record->duplicateForEditing(auth()->id());

                        return redirect(static::canEdit($copy)
                            ? static::getUrl('manage-items', ['record' => $copy])
                            : static::getUrl('index'));
                    }),
                Tables\Actions\DeleteAction::make()->visible(fn (PriceTable $record) => ! $record->published_at),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make()
                        ->using(function (\Illuminate\Support\Collection $records): void {
                            $records->each(function (PriceTable $record): void {
                                if (! $record->published_at && \Illuminate\Support\Facades\Gate::allows('delete', $record)) {
                                    $record->delete();
                                }
                            });
                        }),
                ]),
            ])
            ->defaultSort('name');
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\ClientsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index'        => Pages\ListPriceTables::route('/'),
            'create'       => Pages\CreatePriceTable::route('/create'),
            'edit'         => Pages\EditPriceTable::route('/{record}/edit'),
            'manage-items' => Pages\ManagePriceTableItems::route('/{record}/precos'),
        ];
    }
}
