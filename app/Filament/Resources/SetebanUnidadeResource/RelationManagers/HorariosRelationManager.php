<?php

namespace App\Filament\Resources\SetebanUnidadeResource\RelationManagers;

use App\Enums\SetebanHorarioTipo;
use App\Models\SetebanConteudoAuditLog;
use App\Models\SetebanConteudoVersao;
use App\Models\SetebanHorario;
use App\Models\SetebanUnidade;
use App\Services\Seteban\SetebanHorarioValidator;
use Closure;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Horários de aula e atendimento gerenciados exclusivamente dentro da unidade (sem tela solta).
 */
class HorariosRelationManager extends RelationManager
{
    protected static string $relationship = 'horarios';

    protected static ?string $title = 'Horários de Aula e Atendimento';

    protected static ?string $modelLabel = 'Horário';

    protected static ?string $pluralModelLabel = 'Horários';

    protected static bool $isLazy = false;

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Select::make('tipo')
                    ->label('Tipo de horário')
                    ->options(SetebanHorarioTipo::class)
                    ->default(SetebanHorarioTipo::AULA->value)
                    ->required()
                    ->native(false),

                Forms\Components\TextInput::make('ordem')
                    ->label('Ordem')
                    ->numeric()
                    ->minValue(0)
                    ->default(function (): int {
                        /** @var SetebanUnidade $unidade */
                        $unidade = $this->getOwnerRecord();

                        return (int) ($unidade->horarios()->max('ordem') ?? 0) + 1;
                    }),

                Forms\Components\CheckboxList::make('dias_semana')
                    ->label('Dias da semana')
                    ->options(SetebanHorario::DIAS_SEMANA)
                    ->required()
                    ->minItems(1)
                    ->columns(4)
                    ->columnSpanFull(),

                Forms\Components\TextInput::make('hora_inicio')
                    ->label('Início')
                    ->required()
                    ->mask('99:99')
                    ->regex('/^([01]\d|2[0-3]):[0-5]\d$/')
                    ->placeholder('19:30'),

                Forms\Components\TextInput::make('hora_fim')
                    ->label('Fim')
                    ->required()
                    ->mask('99:99')
                    ->regex('/^([01]\d|2[0-3]):[0-5]\d$/')
                    ->placeholder('20:50')
                    ->rules([
                        fn (Get $get, ?SetebanHorario $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $record): void {
                            $validator = app(SetebanHorarioValidator::class);
                            $inicio = SetebanHorario::normalizeHora((string) $get('hora_inicio'));
                            $fim = SetebanHorario::normalizeHora((string) $value);

                            if (! $validator->isValidTime($inicio) || ! $validator->isValidTime($fim)) {
                                return;
                            }

                            if ($fim <= $inicio) {
                                $fail('O horário de término deve ser posterior ao horário de início.');

                                return;
                            }

                            /** @var SetebanUnidade $unidade */
                            $unidade = $this->getOwnerRecord();
                            $rawTipo = $get('tipo');
                            $tipo = $rawTipo instanceof SetebanHorarioTipo
                                ? $rawTipo->value
                                : (string) $rawTipo;
                            $rawDias = $get('dias_semana');
                            $dias = is_array($rawDias) ? SetebanHorario::normalizeDias($rawDias) : [];

                            if ($tipo === '' || $dias === []) {
                                return;
                            }

                            $conflict = $validator->findOverlap(
                                unidadeId: $unidade->id,
                                tipo: $tipo,
                                diasSemana: $dias,
                                horaInicio: $inicio,
                                horaFim: $fim,
                                ignoreId: $record?->id,
                            );

                            if ($conflict !== null) {
                                $sharedDays = array_values(array_intersect($dias, $conflict->dias_semana));
                                $daysLabel = implode(', ', array_map(
                                    fn (string $dia): string => SetebanHorario::DIAS_SEMANA[$dia] ?? $dia,
                                    $sharedDays,
                                ));

                                $fail("Este horário sobrepõe outro cadastro ({$conflict->faixaFormatada()}) em {$daysLabel}.");
                            }
                        },
                    ]),

                Forms\Components\TextInput::make('observacao')
                    ->label('Observação')
                    ->maxLength(200)
                    ->placeholder('Ex.: quinzenal, exceto feriados')
                    ->columnSpanFull(),
            ])
            ->columns(2);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('hora_inicio')
            ->columns([
                Tables\Columns\TextColumn::make('ordem')
                    ->label('Ordem')
                    ->sortable(),

                Tables\Columns\TextColumn::make('tipo')
                    ->label('Tipo')
                    ->badge()
                    ->sortable(),

                Tables\Columns\TextColumn::make('dias_semana')
                    ->label('Dias da semana')
                    ->formatStateUsing(fn (SetebanHorario $record): string => $record->diasFormatados()),

                Tables\Columns\TextColumn::make('hora_inicio')
                    ->label('Horário')
                    ->formatStateUsing(fn (SetebanHorario $record): string => $record->faixaFormatada()),

                Tables\Columns\TextColumn::make('observacao')
                    ->label('Observação')
                    ->placeholder('—'),
            ])
            ->reorderable('ordem')
            ->defaultSort('ordem')
            ->filters([
                Tables\Filters\SelectFilter::make('tipo')
                    ->label('Tipo')
                    ->options(SetebanHorarioTipo::class),
            ])
            ->headerActions([
                Tables\Actions\CreateAction::make()->label('Adicionar horário'),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([])
            ->emptyStateHeading('Nenhum horário cadastrado')
            ->emptyStateDescription('No site público, unidades sem horário cadastrado exibem: "'.SetebanHorario::MENSAGEM_SEM_HORARIO.'".');
    }

    /**
     * Garante atualização de `updated_by`, auditoria e incremento de `seteban_conteudo_versao`
     * ao reordenar horários por arrastar.
     *
     * @param  array<int|string>  $order
     */
    public function reorderTable(array $order): void
    {
        parent::reorderTable($order);

        if ($order === []) {
            return;
        }

        /** @var SetebanUnidade $unidade */
        $unidade = $this->getOwnerRecord();
        $orderedIds = array_values(array_map('intval', $order));
        $userId = Auth::check() ? (int) Auth::id() : null;

        SetebanHorario::query()
            ->where('unidade_id', $unidade->id)
            ->whereIn('id', $orderedIds)
            ->update([
                'updated_by' => $userId,
                'updated_at' => now(),
            ]);

        $ip = null;
        $userAgent = null;

        if (app()->bound('request')) {
            $request = request();
            $ip = $request->ip();
            $rawAgent = $request->userAgent();
            $userAgent = is_string($rawAgent) && $rawAgent !== ''
                ? Str::limit($rawAgent, 255, '')
                : null;
        }

        SetebanConteudoAuditLog::query()->create([
            'recurso' => 'seteban_horarios',
            'registro_id' => $orderedIds[0],
            'acao' => 'reordered',
            'user_id' => $userId,
            'valores_anteriores' => null,
            'valores_novos' => [
                'unidade_id' => $unidade->id,
                'ordem_ids' => $orderedIds,
            ],
            'ip' => $ip,
            'user_agent' => $userAgent,
            'created_at' => now(),
        ]);

        SetebanConteudoVersao::bump('seteban_horarios', $userId);
    }
}
