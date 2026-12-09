<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SetebanCursoResource\Pages;
use App\Filament\Resources\SetebanCursoResource\RelationManagers;
use App\Models\SetebanCurso;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Str;

/**
 * Cadastro de cursos e grade curricular do SETEBAN-GO no grupo "SETEBAN — Site".
 */
class SetebanCursoResource extends Resource
{
    protected static ?string $model = SetebanCurso::class;

    protected static ?string $navigationIcon = 'heroicon-o-book-open';

    protected static ?string $navigationGroup = 'SETEBAN — Site';

    protected static ?string $navigationLabel = 'Cursos';

    protected static ?string $modelLabel = 'Curso';

    protected static ?string $pluralModelLabel = 'Cursos';

    protected static ?string $slug = 'seteban/site/cursos';

    protected static ?int $navigationSort = 20;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $recordTitleAttribute = 'nome';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Identificação do Curso')
                    ->description('Informações principais exibidas em /cursos, /cursos/{slug}, matrícula e JSON-LD Course.')
                    ->schema([
                        Forms\Components\TextInput::make('nome')
                            ->label('Nome do curso')
                            ->required()
                            ->maxLength(150)
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (string $operation, ?string $state, Set $set, Get $get): void {
                                if ($operation === 'create' && blank($get('slug')) && filled($state)) {
                                    $set('slug', Str::slug($state));
                                }
                            })
                            ->placeholder('Ex.: Bacharel Livre em Teologia'),

                        Forms\Components\TextInput::make('slug')
                            ->label('Slug (identificador imutável)')
                            ->required()
                            ->maxLength(80)
                            ->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')
                            ->unique(SetebanCurso::class, 'slug', ignoreRecord: true)
                            ->disabledOn('edit')
                            ->dehydrated(fn (string $operation): bool => $operation === 'create')
                            ->placeholder('Ex.: bacharel-livre-em-teologia')
                            ->helperText('Identificador usado nas URLs do site e nas pré-inscrições. Não pode ser alterado após a criação.'),

                        Forms\Components\TextInput::make('tipo')
                            ->label('Tipo / Nível')
                            ->maxLength(60)
                            ->datalist(['Bacharelado Livre', 'Curso Livre', 'Extensão', 'Especialização', 'Médio em Teologia'])
                            ->placeholder('Ex.: Bacharelado Livre'),

                        Forms\Components\Select::make('modalidade')
                            ->label('Modalidade')
                            ->options([
                                'Presencial' => 'Presencial',
                                'Semipresencial' => 'Semipresencial',
                                'EAD' => 'EAD',
                                'Presencial e Semipresencial' => 'Presencial e Semipresencial',
                            ])
                            ->default('Presencial')
                            ->required()
                            ->native(false),

                        Forms\Components\TextInput::make('duracao')
                            ->label('Duração')
                            ->maxLength(80)
                            ->placeholder('Ex.: 4 anos (8 semestres)'),

                        Forms\Components\Toggle::make('inclui_projeto_final')
                            ->label('Inclui Projeto Final / TCC')
                            ->default(false)
                            ->inline(false),
                    ])
                    ->columns(2),

                Forms\Components\Section::make('Carga Horária')
                    ->description('A soma das disciplinas cadastradas na grade é exibida como apoio. O campo manual prevalece quando a coordenação definir outro número.')
                    ->schema([
                        Forms\Components\Placeholder::make('carga_horaria_calculada_apoio')
                            ->label('Soma das disciplinas (apoio)')
                            ->content(function (?SetebanCurso $record): string {
                                if ($record === null) {
                                    return 'Salve o curso e adicione disciplinas para calcular.';
                                }

                                $soma = $record->cargaHorariaCalculada();

                                return $soma > 0
                                    ? "{$soma} h (calculado a partir das disciplinas da grade)"
                                    : '0 h (nenhuma disciplina com carga horária informada)';
                            }),

                        Forms\Components\TextInput::make('carga_horaria_total')
                            ->label('Carga horária total (manual, em horas)')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->maxValue(20000)
                            ->suffix('h')
                            ->placeholder('Opcional: sobrescreve a soma das disciplinas')
                            ->helperText('Deixe em branco para usar automaticamente a soma das disciplinas.'),
                    ])
                    ->columns(2),

                Forms\Components\Section::make('Descrição, Público e Admissão')
                    ->schema([
                        Forms\Components\Textarea::make('objetivo')
                            ->label('Objetivo do curso')
                            ->rows(3)
                            ->columnSpanFull(),

                        Forms\Components\TagsInput::make('publico')
                            ->label('Público-alvo')
                            ->placeholder('Digite um perfil e pressione Enter')
                            ->helperText('Liste os perfis de público atendidos pelo curso.')
                            ->columnSpanFull(),

                        Forms\Components\Textarea::make('requisitos_admissao')
                            ->label('Requisitos de admissão')
                            ->rows(3)
                            ->columnSpanFull(),
                    ]),

                Forms\Components\Section::make('Oferta, Ordem e Status')
                    ->schema([
                        Forms\Components\Select::make('unidades')
                            ->label('Unidades onde o curso é oferecido')
                            ->relationship('unidades', 'nome')
                            ->multiple()
                            ->preload()
                            ->searchable()
                            ->columnSpanFull(),

                        Forms\Components\TextInput::make('ordem')
                            ->label('Ordem de exibição')
                            ->numeric()
                            ->minValue(0)
                            ->default(fn (): int => (int) (SetebanCurso::query()->max('ordem') ?? 0) + 1),

                        Forms\Components\Toggle::make('ativo')
                            ->label('Curso ativo no site e na matrícula')
                            ->default(true)
                            ->inline(false)
                            ->helperText('Ao desativar, o curso sai do site e do formulário de matrícula, mas continua aparecendo nas pré-inscrições antigas.'),

                        Forms\Components\Toggle::make('exibir_valores_site')
                            ->label('Exibir valores no site')
                            ->default(false)
                            ->inline(false)
                            ->helperText('Quando desligado, o site público continua exibindo "Consulte a secretaria" mesmo com valores cadastrados.'),
                    ])
                    ->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('ordem')
                    ->label('Ordem')
                    ->sortable(),

                Tables\Columns\TextColumn::make('nome')
                    ->label('Curso')
                    ->description(fn (SetebanCurso $record): string => $record->slug)
                    ->searchable(['nome', 'slug'])
                    ->sortable()
                    ->weight('medium'),

                Tables\Columns\TextColumn::make('modalidade')
                    ->label('Modalidade')
                    ->badge()
                    ->color('info')
                    ->sortable(),

                Tables\Columns\TextColumn::make('disciplinas_count')
                    ->label('Disciplinas')
                    ->counts('disciplinas')
                    ->sortable(),

                Tables\Columns\TextColumn::make('carga_horaria_total')
                    ->label('Carga horária')
                    ->formatStateUsing(function (SetebanCurso $record): string {
                        $efetiva = $record->cargaHorariaEfetiva();

                        return $efetiva !== null ? "{$efetiva} h" : 'A definir';
                    }),

                Tables\Columns\ToggleColumn::make('ativo')
                    ->label('Ativo')
                    ->sortable(),

                Tables\Columns\ToggleColumn::make('exibir_valores_site')
                    ->label('Exibir valores')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('updated_at')
                    ->label('Atualizado em')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->reorderable('ordem')
            ->defaultSort('ordem')
            ->filters([
                Tables\Filters\TernaryFilter::make('ativo')
                    ->label('Situação')
                    ->trueLabel('Ativos')
                    ->falseLabel('Inativos'),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([]);
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\DisciplinasRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSetebanCursos::route('/'),
            'create' => Pages\CreateSetebanCurso::route('/create'),
            'edit' => Pages\EditSetebanCurso::route('/{record}/edit'),
        ];
    }
}
