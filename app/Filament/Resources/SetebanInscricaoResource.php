<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SetebanInscricaoResource\Pages;
use App\Models\SetebanInscricao;
use Filament\Forms;
use Filament\Forms\Set;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Filters\Indicator;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Listagem e ficha somente leitura das pré-inscrições gravadas pelo site do SETEBAN-GO.
 */
class SetebanInscricaoResource extends Resource
{
    public const LIST_CONTEXT_SESSION_KEY = 'seteban_inscricoes.list_context';

    protected static ?string $model = SetebanInscricao::class;

    protected static ?string $navigationIcon = 'heroicon-o-academic-cap';

    protected static ?string $navigationGroup = 'SETEBAN-GO';

    protected static ?string $navigationLabel = 'Inscrições SETEBAN';

    protected static ?string $modelLabel = 'Inscrição SETEBAN';

    protected static ?string $pluralModelLabel = 'Inscrições SETEBAN';

    protected static ?string $slug = 'seteban/inscricoes';

    protected static ?int $navigationSort = 1;

    protected static bool $hasTitleCaseModelLabel = false;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $count = SetebanInscricao::query()->ultimosDias(7)->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'primary';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Inscrições nos últimos 7 dias';
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist
            ->schema([
                Infolists\Components\Section::make('Proteção de Dados (LGPD)')
                    ->description(fn (): string => SetebanInscricao::lgpdNotice())
                    ->compact()
                    ->schema([]),

                Infolists\Components\Section::make('Candidato')
                    ->columns(2)
                    ->schema([
                        Infolists\Components\TextEntry::make('nome')
                            ->label('Nome')
                            ->weight('semibold'),

                        Infolists\Components\TextEntry::make('email')
                            ->label('E-mail')
                            ->copyable(),

                        Infolists\Components\TextEntry::make('whatsapp')
                            ->label('WhatsApp')
                            ->copyable(),

                        Infolists\Components\TextEntry::make('cidade_uf')
                            ->label('Cidade/UF')
                            ->placeholder('—'),
                    ]),

                Infolists\Components\Section::make('Igreja')
                    ->columns(2)
                    ->schema([
                        Infolists\Components\TextEntry::make('igreja')
                            ->label('Igreja')
                            ->placeholder('—'),

                        Infolists\Components\TextEntry::make('pastor')
                            ->label('Pastor')
                            ->placeholder('—'),
                    ]),

                Infolists\Components\Section::make('Interesse')
                    ->columns(3)
                    ->schema([
                        Infolists\Components\TextEntry::make('curso')
                            ->label('Curso')
                            ->formatStateUsing(fn (string $state): string => SetebanInscricao::cursoLabel($state)),

                        Infolists\Components\TextEntry::make('modalidade')
                            ->label('Modalidade')
                            ->placeholder('—'),

                        Infolists\Components\TextEntry::make('unidade')
                            ->label('Unidade')
                            ->formatStateUsing(fn (string $state): string => SetebanInscricao::unidadeLabel($state))
                            ->badge()
                            ->color('info'),

                        // Texto puro escapado pelo Blade (nunca usar ->html() para evitar XSS do formulário público).
                        Infolists\Components\TextEntry::make('observacoes')
                            ->label('Observações')
                            ->placeholder('Nenhuma observação informada.')
                            ->extraAttributes(['class' => 'whitespace-pre-line'])
                            ->columnSpanFull(),
                    ]),

                Infolists\Components\Section::make('Registro')
                    ->columns(3)
                    ->schema([
                        Infolists\Components\TextEntry::make('created_at')
                            ->label('Data da inscrição')
                            ->dateTime('d/m/Y H:i'),

                        Infolists\Components\TextEntry::make('origem')
                            ->label('Origem')
                            ->badge()
                            ->color('gray'),

                        Infolists\Components\TextEntry::make('lgpd_consentimento_em')
                            ->label('Consentimento LGPD')
                            ->dateTime('d/m/Y H:i'),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('created_at')
                    ->label('Data da inscrição')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),

                Tables\Columns\TextColumn::make('nome')
                    ->label('Nome')
                    ->searchable()
                    ->sortable()
                    ->weight('medium'),

                Tables\Columns\TextColumn::make('whatsapp')
                    ->label('WhatsApp')
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        $digits = SetebanInscricao::normalizeWhatsappSearchDigits($search);

                        if ($digits === '') {
                            return $query->whereRaw('0 = 1');
                        }

                        if (strlen($digits) === 11) {
                            return $query->where('seteban_inscricoes.whatsapp_digits', $digits);
                        }

                        return $query->where('seteban_inscricoes.whatsapp_digits', 'like', '%'.$digits.'%');
                    }),

                Tables\Columns\TextColumn::make('email')
                    ->label('E-mail')
                    ->searchable()
                    ->sortable()
                    ->copyable(),

                Tables\Columns\TextColumn::make('unidade')
                    ->label('Unidade')
                    ->formatStateUsing(fn (string $state): string => SetebanInscricao::unidadeLabel($state))
                    ->badge()
                    ->color('info')
                    ->sortable(),

                Tables\Columns\TextColumn::make('curso')
                    ->label('Curso')
                    ->formatStateUsing(fn (string $state): string => SetebanInscricao::cursoLabel($state))
                    ->sortable(),

                Tables\Columns\TextColumn::make('cidade_uf')
                    ->label('Cidade/UF')
                    ->placeholder('—')
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->paginated([10, 25, 50, 100])
            ->defaultPaginationPageOption(25)
            ->filters([
                Tables\Filters\SelectFilter::make('unidade')
                    ->label('Unidade')
                    ->options(fn (): array => SetebanInscricao::unidadeOptions()),

                Tables\Filters\SelectFilter::make('curso')
                    ->label('Curso')
                    ->options(fn (): array => SetebanInscricao::cursoOptions()),

                Tables\Filters\Filter::make('periodo')
                    ->label('Período da inscrição')
                    ->form([
                        Forms\Components\Select::make('atalho')
                            ->label('Atalho')
                            ->placeholder('Personalizado')
                            ->options([
                                'ultimos_7_dias' => 'Últimos 7 dias',
                                'este_mes' => 'Este mês',
                            ])
                            ->live()
                            ->afterStateUpdated(function (?string $state, Set $set): void {
                                if (filled($state)) {
                                    $set('from', null);
                                    $set('until', null);
                                }
                            }),

                        Forms\Components\DatePicker::make('from')
                            ->label('De')
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->live()
                            ->afterStateUpdated(function (?string $state, Set $set): void {
                                if (filled($state)) {
                                    $set('atalho', null);
                                }
                            }),

                        Forms\Components\DatePicker::make('until')
                            ->label('Até')
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->live()
                            ->afterStateUpdated(function (?string $state, Set $set): void {
                                if (filled($state)) {
                                    $set('atalho', null);
                                }
                            }),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => self::applyPeriodFilter($query, $data))
                    ->indicateUsing(function (array $data): array {
                        $indicators = [];
                        $atalho = $data['atalho'] ?? null;

                        if ($atalho === 'ultimos_7_dias') {
                            $indicators[] = Indicator::make('Período: Últimos 7 dias')->removeField('atalho');

                            return $indicators;
                        }

                        if ($atalho === 'este_mes') {
                            $indicators[] = Indicator::make('Período: Este mês')->removeField('atalho');

                            return $indicators;
                        }

                        if (filled($data['from'] ?? null)) {
                            $indicators[] = Indicator::make('De '.Carbon::parse($data['from'])->format('d/m/Y'))->removeField('from');
                        }

                        if (filled($data['until'] ?? null)) {
                            $indicators[] = Indicator::make('Até '.Carbon::parse($data['until'])->format('d/m/Y'))->removeField('until');
                        }

                        return $indicators;
                    }),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()->label('Ver ficha'),
            ])
            ->bulkActions([]);
    }

    /**
     * Aplica o filtro de período de forma sargável no índice `created_at`.
     *
     * @param  Builder<SetebanInscricao>  $query
     * @param  array<string, mixed>  $data
     * @return Builder<SetebanInscricao>
     */
    public static function applyPeriodFilter(Builder $query, array $data): Builder
    {
        $atalho = $data['atalho'] ?? null;

        if ($atalho === 'ultimos_7_dias') {
            return $query->where('seteban_inscricoes.created_at', '>=', now()->subDays(7));
        }

        if ($atalho === 'este_mes') {
            return $query->whereBetween('seteban_inscricoes.created_at', [
                now()->startOfMonth(),
                now()->endOfMonth(),
            ]);
        }

        return $query
            ->when(
                $data['from'] ?? null,
                fn (Builder $q, string $date): Builder => $q->where(
                    'seteban_inscricoes.created_at',
                    '>=',
                    Carbon::parse($date)->startOfDay()
                )
            )
            ->when(
                $data['until'] ?? null,
                fn (Builder $q, string $date): Builder => $q->where(
                    'seteban_inscricoes.created_at',
                    '<=',
                    Carbon::parse($date)->endOfDay()
                )
            );
    }

    /**
     * Reaplica filtros e busca ativos da listagem para a navegação anterior/próxima na ficha.
     *
     * @param  Builder<SetebanInscricao>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<SetebanInscricao>
     */
    public static function applyListContext(Builder $query, array $filters = [], ?string $search = null): Builder
    {
        $unidade = $filters['unidade']['value'] ?? null;
        if (is_string($unidade) && filled($unidade)) {
            $query->where('seteban_inscricoes.unidade', $unidade);
        }

        $curso = $filters['curso']['value'] ?? null;
        if (is_string($curso) && filled($curso)) {
            $query->where('seteban_inscricoes.curso', $curso);
        }

        $periodo = $filters['periodo'] ?? null;
        if (is_array($periodo)) {
            self::applyPeriodFilter($query, $periodo);
        }

        $search = is_string($search) ? trim($search) : '';
        if ($search === '') {
            return $query;
        }

        if (preg_match('/^[\d\s()+\-.]+$/', $search) === 1) {
            $digits = SetebanInscricao::normalizeWhatsappSearchDigits($search);

            if ($digits !== '') {
                return $query->where(function (Builder $subQuery) use ($digits, $search): void {
                    if (strlen($digits) === 11) {
                        $subQuery->where('seteban_inscricoes.whatsapp_digits', $digits);
                    } else {
                        $subQuery->where('seteban_inscricoes.whatsapp_digits', 'like', '%'.$digits.'%');
                    }

                    $subQuery->orWhere('seteban_inscricoes.nome', 'like', '%'.$search.'%')
                        ->orWhere('seteban_inscricoes.email', 'like', '%'.$search.'%');
                });
            }
        }

        $words = array_filter(
            preg_split('/\s+/', $search) ?: [],
            fn (string $word): bool => $word !== ''
        );

        foreach ($words as $word) {
            $digits = SetebanInscricao::normalizeWhatsappSearchDigits($word);
            $query->where(function (Builder $subQuery) use ($word, $digits): void {
                $subQuery->where('seteban_inscricoes.nome', 'like', '%'.$word.'%')
                    ->orWhere('seteban_inscricoes.email', 'like', '%'.$word.'%');

                if ($digits !== '') {
                    $subQuery->orWhere('seteban_inscricoes.whatsapp_digits', 'like', '%'.$digits.'%');
                }
            });
        }

        return $query;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSetebanInscricoes::route('/'),
            'view' => Pages\ViewSetebanInscricao::route('/{record}'),
        ];
    }
}
