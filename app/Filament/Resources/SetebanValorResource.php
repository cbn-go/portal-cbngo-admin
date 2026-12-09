<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SetebanValorResource\Pages;
use App\Models\SetebanCurso;
use App\Models\SetebanUnidade;
use App\Models\SetebanValor;
use Closure;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Cadastro de valores e condições de pagamento do SETEBAN-GO no grupo "SETEBAN — Site".
 */
class SetebanValorResource extends Resource
{
    protected static ?string $model = SetebanValor::class;

    protected static ?string $navigationIcon = 'heroicon-o-currency-dollar';

    protected static ?string $navigationGroup = 'SETEBAN — Site';

    protected static ?string $navigationLabel = 'Valores';

    protected static ?string $modelLabel = 'Valor';

    protected static ?string $pluralModelLabel = 'Valores';

    protected static ?string $slug = 'seteban/site/valores';

    protected static ?int $navigationSort = 30;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $recordTitleAttribute = 'descricao';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Curso, Unidade e Item')
                    ->description('Um valor específico da unidade substitui o valor geral com a mesma descrição enquanto estiver vigente.')
                    ->schema([
                        Forms\Components\Select::make('curso_id')
                            ->label('Curso')
                            ->options(fn (): array => SetebanCurso::query()->ordenados()->pluck('nome', 'id')->all())
                            ->required()
                            ->searchable()
                            ->native(false),

                        Forms\Components\Select::make('unidade_id')
                            ->label('Unidade')
                            ->options(fn (): array => SetebanUnidade::query()->ordenadas()->pluck('nome', 'id')->all())
                            ->placeholder('Todas as unidades (Geral)')
                            ->searchable()
                            ->native(false)
                            ->helperText('Deixe vazio para aplicar a todas as unidades.'),

                        Forms\Components\TextInput::make('descricao')
                            ->label('Descrição')
                            ->required()
                            ->maxLength(120)
                            ->datalist(['Matrícula', 'Mensalidade', 'Material didático', 'Taxa de formatura'])
                            ->placeholder('Ex.: Matrícula, Mensalidade, Material didático')
                            ->columnSpanFull(),
                    ])
                    ->columns(2),

                Forms\Components\Section::make('Valor, Parcelas e Condições')
                    ->schema([
                        Forms\Components\TextInput::make('valor_reais')
                            ->label('Valor (em reais)')
                            ->prefix('R$')
                            ->required()
                            ->placeholder('185,50')
                            ->rules([
                                fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                                    $centavos = SetebanValor::reaisParaCentavos(is_scalar($value) ? (string) $value : null);

                                    if ($centavos === null) {
                                        $fail('Informe um valor monetário válido (ex.: 185,50).');

                                        return;
                                    }

                                    if ($centavos < 0) {
                                        $fail('O valor não pode ser negativo.');
                                    }
                                },
                            ])
                            ->helperText('Armazenado internamente em centavos. Valores negativos são recusados.'),

                        Forms\Components\TextInput::make('parcelas')
                            ->label('Quantidade de parcelas')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->maxValue(120)
                            ->placeholder('Ex.: 12 (opcional)'),

                        Forms\Components\TextInput::make('observacao')
                            ->label('Observação / Condição')
                            ->maxLength(255)
                            ->placeholder('Ex.: Desconto para pastores · Pagamento até o dia 10')
                            ->columnSpanFull(),
                    ])
                    ->columns(2),

                Forms\Components\Section::make('Vigência e Ordem')
                    ->description('O site público exibe apenas os valores vigentes hoje (início ≤ hoje e sem fim ou fim ≥ hoje).')
                    ->schema([
                        Forms\Components\DatePicker::make('vigencia_inicio')
                            ->label('Vigência — Início')
                            ->required()
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->default(now()->toDateString()),

                        Forms\Components\DatePicker::make('vigencia_fim')
                            ->label('Vigência — Fim (opcional)')
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->afterOrEqual('vigencia_inicio')
                            ->helperText('Deixe vazio para vigência sem data de término.'),

                        Forms\Components\TextInput::make('ordem')
                            ->label('Ordem de exibição')
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->default(fn (): int => (int) (SetebanValor::query()->max('ordem') ?? 0) + 1),
                    ])
                    ->columns(3),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('ordem')
                    ->label('Ordem')
                    ->sortable(),

                Tables\Columns\TextColumn::make('curso.nome')
                    ->label('Curso')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('unidade.nome')
                    ->label('Unidade')
                    ->placeholder('Todas (Geral)')
                    ->badge()
                    ->color(fn (?string $state): string => $state !== null ? 'info' : 'gray')
                    ->sortable(),

                Tables\Columns\TextColumn::make('descricao')
                    ->label('Descrição')
                    ->searchable()
                    ->weight('medium'),

                Tables\Columns\TextColumn::make('valor_centavos')
                    ->label('Valor')
                    ->formatStateUsing(fn (SetebanValor $record): string => $record->valorFormatado())
                    ->sortable(),

                Tables\Columns\TextColumn::make('parcelas')
                    ->label('Parcelas')
                    ->formatStateUsing(fn (?int $state): string => $state !== null ? "{$state}x" : '—')
                    ->sortable(),

                Tables\Columns\TextColumn::make('vigencia_inicio')
                    ->label('Vigência')
                    ->formatStateUsing(function (SetebanValor $record): string {
                        $inicio = $record->vigencia_inicio->format('d/m/Y');
                        $fim = $record->vigencia_fim?->format('d/m/Y') ?? 'Sem término';

                        return "{$inicio} → {$fim}";
                    }),

                Tables\Columns\TextColumn::make('status_vigencia')
                    ->label('Status')
                    ->getStateUsing(fn (SetebanValor $record): string => match ($record->statusVigencia()) {
                        'futuro' => 'Futuro',
                        'vencido' => 'Vencido',
                        default => 'Vigente',
                    })
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'Vigente' => 'success',
                        'Futuro' => 'warning',
                        default => 'gray',
                    }),

                Tables\Columns\TextColumn::make('observacao')
                    ->label('Observação')
                    ->placeholder('—')
                    ->limit(40)
                    ->toggleable(),
            ])
            ->reorderable('ordem')
            ->defaultSort('ordem')
            ->filters([
                Tables\Filters\SelectFilter::make('curso_id')
                    ->label('Curso')
                    ->options(fn (): array => SetebanCurso::query()->ordenados()->pluck('nome', 'id')->all()),

                Tables\Filters\SelectFilter::make('unidade_id')
                    ->label('Unidade')
                    ->options(fn (): array => ['__geral__' => 'Todas as unidades (Geral)'] + SetebanUnidade::query()->ordenadas()->pluck('nome', 'id')->all())
                    ->query(function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;

                        if ($value === '__geral__') {
                            return $query->whereNull('seteban_valores.unidade_id');
                        }

                        if (filled($value)) {
                            return $query->where('seteban_valores.unidade_id', (int) $value);
                        }

                        return $query;
                    }),

                Tables\Filters\SelectFilter::make('vigencia')
                    ->label('Vigência')
                    ->options([
                        'vigente' => 'Vigentes hoje',
                        'futuro' => 'Futuros',
                        'vencido' => 'Vencidos',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $hoje = now()->toDateString();

                        return match ($data['value'] ?? null) {
                            'vigente' => $query
                                ->whereDate('seteban_valores.vigencia_inicio', '<=', $hoje)
                                ->where(fn (Builder $q): Builder => $q->whereNull('seteban_valores.vigencia_fim')->orWhereDate('seteban_valores.vigencia_fim', '>=', $hoje)),
                            'futuro' => $query->whereDate('seteban_valores.vigencia_inicio', '>', $hoje),
                            'vencido' => $query->whereNotNull('seteban_valores.vigencia_fim')->whereDate('seteban_valores.vigencia_fim', '<', $hoje),
                            default => $query,
                        };
                    }),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSetebanValores::route('/'),
            'create' => Pages\CreateSetebanValor::route('/create'),
            'edit' => Pages\EditSetebanValor::route('/{record}/edit'),
        ];
    }
}
