<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SetebanInscricaoResource\Pages;
use App\Models\SetebanInscricao;
use Filament\Forms;
use Filament\Forms\Set;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Filters\Indicator;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Listagem somente leitura das pré-inscrições gravadas pelo site do SETEBAN-GO.
 */
class SetebanInscricaoResource extends Resource
{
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
                    ->query(function (Builder $query, array $data): Builder {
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
                    })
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
            ->actions([])
            ->bulkActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSetebanInscricoes::route('/'),
        ];
    }
}
