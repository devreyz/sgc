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
                            ->maxLength(100),

                        Forms\Components\TextInput::make('name')
                            ->label('Nome')
                            ->required()
                            ->maxLength(255),
                        Forms\Components\Select::make('global_product_id')
                            ->label('Catálogo do SGC')
                            ->relationship('globalProduct', 'name')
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
