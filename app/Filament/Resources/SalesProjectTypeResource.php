<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SalesProjectTypeResource\Pages;
use App\Filament\Traits\TenantScoped;
use App\Models\SalesProject;
use App\Models\SalesProjectType;
use App\Services\Accounting\AccountingAccessService;
use App\Services\Accounting\ConabPrecisionSimulation;
use App\Services\ProjectFinancialPolicyResolver;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SalesProjectTypeResource extends Resource
{
    use TenantScoped;

    protected static ?string $model = SalesProjectType::class;

    protected static ?string $navigationIcon = 'heroicon-o-tag';

    protected static ?string $navigationGroup = 'Projetos de Venda';

    protected static ?string $modelLabel = 'Tipo de Projeto';

    protected static ?string $pluralModelLabel = 'Tipos de Projeto';

    protected static ?int $navigationSort = 2;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Tipo de Projeto')
                ->description('Crie categorias proprias para organizar projetos e personalizar seus comprovantes.')
                ->schema([
                    Forms\Components\TextInput::make('name')
                        ->label('Nome')
                        ->required()
                        ->maxLength(80)
                        ->live(onBlur: true)
                        ->afterStateUpdated(fn (?string $state, Forms\Set $set) => $set('slug', Str::slug((string) $state, '_'))),
                    Forms\Components\TextInput::make('slug')
                        ->label('Identificador')
                        ->required()
                        ->maxLength(80)
                        ->alphaDash()
                        ->rules([Rule::notIn(array_keys(SalesProjectType::builtInOptions()))])
                        ->unique(
                            ignoreRecord: true,
                            modifyRuleUsing: fn ($rule) => $rule->where('tenant_id', session('tenant_id')),
                        )
                        ->disabled(fn (?SalesProjectType $record): bool => $record !== null)
                        ->dehydrated()
                        ->helperText('Usado internamente. Nao altere depois que o tipo estiver em uso.'),
                    Forms\Components\Select::make('color')
                        ->label('Cor')
                        ->options([
                            'success' => 'Verde',
                            'info' => 'Azul',
                            'warning' => 'Amarelo',
                            'danger' => 'Vermelho',
                            'primary' => 'Destaque',
                            'gray' => 'Cinza',
                        ])
                        ->default('gray')
                        ->required(),
                    Forms\Components\Toggle::make('is_active')
                        ->label('Ativo')
                        ->default(true),
                    Forms\Components\Textarea::make('description')
                        ->label('Descricao')
                        ->rows(3)
                        ->columnSpanFull(),
                ])
                ->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')->label('Nome')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('slug')->label('Identificador')->copyable(),
                Tables\Columns\TextColumn::make('calculation_profile')->label('Método de cálculo')
                    ->state(fn (SalesProjectType $record) => self::calculationStatus($record)['effective_profile'])
                    ->formatStateUsing(fn (string $state) => str_replace('_', ' ', $state))
                    ->description(fn (SalesProjectType $record) => match (self::calculationStatus($record)['status']) {
                        'EXPERIMENTAL' => 'CONAB experimental',
                        'SCHEDULED' => 'CONAB com ativação agendada',
                        'APPROVED' => 'CONAB homologada',
                        default => null,
                    }),
                Tables\Columns\TextColumn::make('color')->label('Cor')->badge()->color(fn (string $state) => $state),
                Tables\Columns\IconColumn::make('is_active')->label('Ativo')->boolean(),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\Action::make('compareCalculation')->label('Comparar cálculos')
                    ->visible(fn (SalesProjectType $record) => Gate::allows('update', $record)
                        && Gate::allows('view_accounting_processes') && self::calculationStatus($record)['profiles'] !== [])
                    ->form([
                        Forms\Components\Select::make('project_id')->label('Projeto')->required()->searchable()
                            ->options(fn (SalesProjectType $record) => self::comparisonProjects($record)->orderBy('title')->pluck('title', 'id')),
                        Forms\Components\DatePicker::make('from')->label('Data inicial')->required(),
                        Forms\Components\DatePicker::make('to')->label('Data final')->required()->afterOrEqual('from'),
                    ])
                    ->action(function (SalesProjectType $record, array $data) {
                        Gate::authorize('update', $record);
                        Gate::authorize('view_accounting_processes');
                        $project = self::comparisonProjects($record)->findOrFail($data['project_id']);
                        $result = app(ConabPrecisionSimulation::class)->compareProject(
                            (int) $record->tenant_id, (int) $project->id, $data['from'], $data['to'],
                        );

                        return response()->streamDownload(
                            fn () => print json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                            'comparacao-financeira.json', ['Content-Type' => 'application/json'],
                        );
                    }),
                Tables\Actions\DeleteAction::make()
                    ->disabled(fn (SalesProjectType $record): bool => SalesProject::query()
                        ->where('tenant_id', $record->tenant_id)
                        ->where('type', $record->slug)
                        ->exists())
                    ->tooltip(fn (SalesProjectType $record): ?string => SalesProject::query()
                        ->where('tenant_id', $record->tenant_id)
                        ->where('type', $record->slug)
                        ->exists()
                            ? 'Este tipo esta em uso e nao pode ser excluido.'
                            : null),
            ]);
    }

    private static function calculationStatus(SalesProjectType $record): array
    {
        return app(ProjectFinancialPolicyResolver::class)->typeStatus((int) $record->tenant_id, $record->slug);
    }

    private static function comparisonProjects(SalesProjectType $record): Builder
    {
        return app(AccountingAccessService::class)->scopeProjects(
            SalesProject::query()->where('tenant_id', $record->tenant_id)->where('type', $record->slug),
            auth()->user(), (int) $record->tenant_id,
        );
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSalesProjectTypes::route('/'),
            'create' => Pages\CreateSalesProjectType::route('/create'),
            'edit' => Pages\EditSalesProjectType::route('/{record}/edit'),
        ];
    }
}
