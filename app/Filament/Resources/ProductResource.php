<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ProductResource\Pages;
use App\Enums\ProductType;
use App\Models\Product;
use App\Models\ProductCategory;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Validation\Rules\Unique;
use App\Filament\Traits\TenantScoped;

class ProductResource extends Resource
{
    use TenantScoped;
    protected static ?string $model = Product::class;

    protected static ?string $navigationIcon = 'heroicon-o-cube';

    protected static ?string $navigationGroup = 'Estoque';

    protected static ?string $modelLabel = 'Produto';

    protected static ?string $pluralModelLabel = 'Produtos';

    protected static ?int $navigationSort = 1;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Dados do Produto')
                    ->schema([
                        Forms\Components\TextInput::make('sku')
                            ->label('SKU / Código')
                            ->unique(ignoreRecord: true, modifyRuleUsing: function (Unique $rule) {
                                return $rule->where('tenant_id', session('tenant_id'));
                            })
                            ->maxLength(60),

                        Forms\Components\TextInput::make('name')
                            ->label('Nome')
                            ->live(debounce: 400)
                            ->required()
                            ->maxLength(255),
                        Forms\Components\Radio::make('global_suggestion')
                            ->label('Sugestões do catálogo')
                            ->visible(fn (Forms\Get $get, string $operation) => $operation === 'create'
                                && ! $get('global_product_id') && mb_strlen(trim((string) $get('name'))) >= 2)
                            ->options(fn (Forms\Get $get) => \App\Models\GlobalProduct::where('active', true)
                                ->search(trim((string) $get('name')))->orderBy('name')->limit(5)->pluck('name', 'id')->all())
                            ->live()->dehydrated(false)
                            ->afterStateUpdated(function ($state, Forms\Set $set, Forms\Get $get) {
                                $item = \App\Models\GlobalProduct::where('active', true)->find($state);
                                if ($item) {
                                    $set('global_product_id', $item->id);
                                    $set('name', $item->name);
                                    $defaults = $item->resolvedFiscalDefaults();
                                    if (blank($get('ncm')) && filled($defaults['ncm'])) $set('ncm', $defaults['ncm']);
                                    if (blank($get('cest')) && filled($defaults['cest'])) $set('cest', $defaults['cest']);
                                    if (blank($get('cfop')) && filled($defaults['cfop'])) $set('cfop', $defaults['cfop']);
                                    if ($get('fiscal_origin') === null) $set('fiscal_origin', $defaults['fiscal_origin']);
                                    if (blank($get('unit')) && filled($defaults['unit'])) $set('unit', $defaults['unit']);
                                }
                                $set('global_suggestion', null);
                            }),
                        Forms\Components\Select::make('global_product_id')
                            ->label('Catálogo do Sinorb')
                            ->relationship('globalProduct', 'name', fn (Builder $query) => $query->where('active', true))
                            ->getSearchResultsUsing(fn (string $search) => \App\Models\GlobalProduct::where('active', true)->search($search)->orderBy('name')->limit(30)->pluck('name', 'id')->all())
                            ->afterStateUpdated(function ($state, Forms\Set $set, Forms\Get $get) {
                                if (! $state) return;
                                $item = \App\Models\GlobalProduct::find($state);
                                if (! $item) return;
                                if (blank($get('name'))) $set('name', $item->name);
                                $defaults = $item->resolvedFiscalDefaults();
                                if (blank($get('ncm')) && filled($defaults['ncm'])) $set('ncm', $defaults['ncm']);
                                if (blank($get('cest')) && filled($defaults['cest'])) $set('cest', $defaults['cest']);
                                if (blank($get('cfop')) && filled($defaults['cfop'])) $set('cfop', $defaults['cfop']);
                                if ($get('fiscal_origin') === null) $set('fiscal_origin', $defaults['fiscal_origin']);
                                if (blank($get('unit')) && filled($defaults['unit'])) $set('unit', $defaults['unit']);
                            })->live()
                            ->searchable(),

                        Forms\Components\Select::make('icon_key')
                            ->label('Ícone Campo (opcional)')
                            ->searchable()
                            ->getSearchResultsUsing(fn (string $search) => \App\Support\CampoProductIcons::options($search))
                            ->getOptionLabelUsing(fn ($value) => \App\Support\CampoProductIcons::items()[$value]['name'] ?? null)
                            ->in(array_keys(\App\Support\CampoProductIcons::items())),

                        Forms\Components\Select::make('category_id')
                            ->label('Categoria')
                            ->relationship('category', 'name')
                            ->searchable()
                            ->preload()
                            ->createOptionForm([
                                Forms\Components\TextInput::make('name')
                                    ->label('Nome')
                                    ->required()
                                    ->maxLength(255),
                            ]),

                        Forms\Components\Select::make('type')
                            ->label('Tipo')
                            ->options(ProductType::class)
                            ->required()
                            ->default(ProductType::PRODUCAO),

                        Forms\Components\TextInput::make('unit')
                            ->label('Unidade')
                            ->required()
                            ->default('kg')
                            ->maxLength(10),

                        Forms\Components\Toggle::make('status')
                            ->label('Ativo')
                            ->default(true),
                    ])
                    ->columns(2),

                Forms\Components\Section::make('Estoque')
                    ->schema([
                        Forms\Components\TextInput::make('current_stock')
                            ->label('Estoque Atual')
                            ->numeric()
                            ->default(0)
                            ->disabled()
                            ->dehydrated(false),

                        Forms\Components\TextInput::make('min_stock')
                            ->label('Estoque Mínimo')
                            ->numeric()
                            ->default(0),

                        Forms\Components\TextInput::make('max_stock')
                            ->label('Estoque Máximo')
                            ->numeric()
                            ->nullable(),
                    ])
                    ->columns(3),

                Forms\Components\Section::make('Dados Fiscais (NF-e / NFC-e)')
                    ->schema([
                        Forms\Components\TextInput::make('ncm')
                            ->label('NCM (8 dígitos)')
                            ->maxLength(8)
                            ->dehydrateStateUsing(fn ($state) => \App\Support\BrazilianProductReference::normalizeDigits($state))
                            ->regex('/^\d{8}$/'),

                        Forms\Components\TextInput::make('cest')
                            ->label('CEST (7 dígitos)')
                            ->maxLength(7)
                            ->dehydrateStateUsing(fn ($state) => \App\Support\BrazilianProductReference::normalizeDigits($state))
                            ->regex('/^\d{7}$/'),

                        Forms\Components\Select::make('cfop')
                            ->label('CFOP padrão')
                            ->options(\App\Support\BrazilianProductReference::commonCfops())
                            ->searchable(),

                        Forms\Components\Select::make('fiscal_origin')
                            ->label('Origem da mercadoria')
                            ->options(\App\Support\BrazilianProductReference::fiscalOrigins())
                            ->default(0),

                        Forms\Components\TextInput::make('gtin')
                            ->label('GTIN / EAN')
                            ->placeholder('SEM GTIN')
                            ->maxLength(14)
                            ->dehydrateStateUsing(fn ($state) => \App\Support\BrazilianProductReference::normalizeGtin($state))
                            ->rule(static fn () => static function (string $attribute, mixed $value, \Closure $fail): void {
                                if (! \App\Support\BrazilianProductReference::isValidGtin(is_string($value) ? $value : null)) {
                                    $fail('Informe "SEM GTIN" ou um código GTIN/EAN válido (8, 12, 13 ou 14 dígitos GS1).');
                                }
                            }),

                        Forms\Components\TextInput::make('unit_taxable')
                            ->label('Unidade tributável (uTrib)')
                            ->maxLength(6)
                            ->placeholder('Até 6 car. (ex: KG)'),
                    ])
                    ->columns(2)
                    ->collapsed(),

                Forms\Components\Section::make('Descrição')
                    ->schema([
                        Forms\Components\Textarea::make('description')
                            ->label('Descrição')
                            ->rows(3)
                            ->columnSpanFull(),
                    ])
                    ->collapsed(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('sku')
                    ->label('SKU')
                    ->searchable(),

                Tables\Columns\ImageColumn::make('icon_url')->label('')->size(40),
                Tables\Columns\TextColumn::make('name')
                    ->label('Nome')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('category.name')
                    ->label('Categoria')
                    ->sortable(),

                Tables\Columns\TextColumn::make('type')
                    ->label('Tipo')
                    ->badge()
                    ->formatStateUsing(fn (ProductType $state): string => $state->label())
                    ->color(fn (ProductType $state): string => $state->color()),

                Tables\Columns\TextColumn::make('unit')
                    ->label('Unidade')
                    ->badge(),

                Tables\Columns\TextColumn::make('current_stock')
                    ->label('Estoque')
                    ->formatStateUsing(fn ($state, Product $record): string => 
                        number_format($state, 2, ',', '.') . ' ' . $record->unit
                    )
                    ->color(fn (Product $record): string => 
                        $record->min_stock >= $record->current_stock ? 'danger' : 'success'
                    ),

                Tables\Columns\IconColumn::make('status')
                    ->label('Ativo')
                    ->boolean(),
            ])
            ->filters([
                Tables\Filters\TrashedFilter::make(),
                Tables\Filters\SelectFilter::make('type')
                    ->label('Tipo')
                    ->options(ProductType::class),
                Tables\Filters\SelectFilter::make('category_id')
                    ->label('Categoria')
                    ->relationship('category', 'name'),
                Tables\Filters\TernaryFilter::make('status')
                    ->label('Ativo'),
                Tables\Filters\Filter::make('low_stock')
                    ->label('Estoque Baixo')
                    ->query(fn (Builder $query): Builder => 
                        $query->whereColumn('current_stock', '<=', 'min_stock')
                    ),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\EditAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                    Tables\Actions\RestoreBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProducts::route('/'),
            'create' => Pages\CreateProduct::route('/create'),
            'view' => Pages\ViewProduct::route('/{record}'),
            'edit' => Pages\EditProduct::route('/{record}/edit'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('globalProduct')
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]);
    }
}
