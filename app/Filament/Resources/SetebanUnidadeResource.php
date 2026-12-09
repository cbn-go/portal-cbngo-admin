<?php

namespace App\Filament\Resources;

use App\Enums\SetebanUnidadeTipo;
use App\Filament\Resources\SetebanUnidadeResource\Pages;
use App\Filament\Resources\SetebanUnidadeResource\RelationManagers;
use App\Filament\Support\SetebanImageField;
use App\Models\SetebanUnidade;
use Closure;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Cadastro de unidades (sede e extensões) do SETEBAN-GO no grupo "SETEBAN — Site".
 */
class SetebanUnidadeResource extends Resource
{
    protected static ?string $model = SetebanUnidade::class;

    protected static ?string $navigationIcon = 'heroicon-o-building-library';

    protected static ?string $navigationGroup = 'SETEBAN — Site';

    protected static ?string $navigationLabel = 'Unidades';

    protected static ?string $modelLabel = 'Unidade';

    protected static ?string $pluralModelLabel = 'Unidades';

    protected static ?string $slug = 'seteban/site/unidades';

    protected static ?int $navigationSort = 10;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $recordTitleAttribute = 'nome';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Identificação')
                    ->description('Dados principais da unidade exibidos no site e vinculados às pré-inscrições.')
                    ->schema([
                        Forms\Components\TextInput::make('nome')
                            ->label('Nome da unidade')
                            ->required()
                            ->maxLength(150)
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (string $operation, ?string $state, Set $set, Get $get): void {
                                if ($operation === 'create' && blank($get('slug')) && filled($state)) {
                                    $set('slug', Str::slug($state));
                                }
                            })
                            ->placeholder('Ex.: Extensão Anápolis'),

                        Forms\Components\TextInput::make('slug')
                            ->label('Slug (identificador imutável)')
                            ->required()
                            ->maxLength(60)
                            ->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')
                            ->unique(SetebanUnidade::class, 'slug', ignoreRecord: true)
                            ->disabledOn('edit')
                            ->dehydrated(fn (string $operation): bool => $operation === 'create')
                            ->placeholder('Ex.: anapolis')
                            ->helperText('Identificador usado nas URLs do site e nas pré-inscrições. Não pode ser alterado após a criação.'),

                        Forms\Components\Select::make('tipo')
                            ->label('Tipo')
                            ->options(SetebanUnidadeTipo::class)
                            ->default(SetebanUnidadeTipo::EXTENSAO->value)
                            ->required()
                            ->native(false),

                        Forms\Components\Select::make('vinculada_a')
                            ->label('Vinculada à unidade')
                            ->options(fn (?SetebanUnidade $record): array => SetebanUnidade::query()
                                ->ordenadas()
                                ->when($record !== null, fn ($query) => $query->where('slug', '!=', $record->slug))
                                ->pluck('nome', 'slug')
                                ->all())
                            ->searchable()
                            ->placeholder('Nenhuma (independente)')
                            ->helperText('Opcional: selecione a unidade sede/polo à qual esta extensão responde.'),

                        Forms\Components\TextInput::make('igreja')
                            ->label('Igreja hospedeira')
                            ->maxLength(150)
                            ->placeholder('Ex.: IV Igreja Batista em Goiânia'),

                        Forms\Components\TextInput::make('direcao')
                            ->label('Direção / Coordenação')
                            ->maxLength(150)
                            ->placeholder('Ex.: Pr. Nome Completo'),
                    ])
                    ->columns(2),

                Forms\Components\Section::make('Endereço')
                    ->schema([
                        Forms\Components\TextInput::make('logradouro')
                            ->label('Logradouro e número')
                            ->required()
                            ->maxLength(200)
                            ->placeholder('Ex.: Av. Independência, nº 4565')
                            ->columnSpanFull(),

                        Forms\Components\TextInput::make('bairro')
                            ->label('Bairro / Setor')
                            ->maxLength(100)
                            ->placeholder('Ex.: Setor Central'),

                        Forms\Components\TextInput::make('cidade')
                            ->label('Cidade')
                            ->required()
                            ->maxLength(100)
                            ->placeholder('Ex.: Goiânia'),

                        Forms\Components\Select::make('uf')
                            ->label('UF')
                            ->options(SetebanUnidade::ufOptions())
                            ->default('GO')
                            ->required()
                            ->searchable()
                            ->rules([Rule::in(SetebanUnidade::UFS_BRASIL)]),

                        Forms\Components\TextInput::make('cep')
                            ->label('CEP')
                            ->mask('99999-999')
                            ->maxLength(9)
                            ->regex('/^\d{5}-\d{3}$/')
                            ->placeholder('74045-010'),
                    ])
                    ->columns(2),

                Forms\Components\Section::make('Contatos')
                    ->schema([
                        Forms\Components\TextInput::make('telefone')
                            ->label('Telefone fixo')
                            ->tel()
                            ->mask('(99) 9999-9999')
                            ->maxLength(20)
                            ->placeholder('(62) 3284-2899'),

                        Forms\Components\TextInput::make('whatsapp')
                            ->label('WhatsApp')
                            ->tel()
                            ->mask('(99) 99999-9999')
                            ->maxLength(20)
                            ->placeholder('(62) 98163-1570'),

                        Forms\Components\TextInput::make('email')
                            ->label('E-mail da unidade')
                            ->email()
                            ->maxLength(190)
                            ->placeholder('secretaria@setebango.com.br')
                            ->columnSpanFull(),
                    ])
                    ->columns(2),

                Forms\Components\Section::make('Foto da Unidade')
                    ->description('Opcional. Ao enviar uma foto, o texto alternativo é obrigatório e uma versão WebP otimizada (até 1600 px) é gerada no disco `seteban`.')
                    ->schema([
                        Forms\Components\Placeholder::make('foto_atual_preview')
                            ->label('Prévia da foto atual')
                            ->visible(fn (?SetebanUnidade $record): bool => $record !== null && filled($record->foto_caminho))
                            ->content(function (?SetebanUnidade $record): HtmlString {
                                if ($record === null || blank($record->foto_caminho)) {
                                    return new HtmlString('—');
                                }

                                $url = e((string) $record->fotoUrl());
                                $alt = e((string) ($record->foto_alt ?? $record->nome));
                                $dims = ($record->foto_largura !== null && $record->foto_altura !== null)
                                    ? "<span class=\"text-xs text-gray-500\">{$record->foto_largura} × {$record->foto_altura} px</span>"
                                    : '';

                                return new HtmlString(
                                    '<div class="flex flex-col gap-1">'
                                    ."<img src=\"{$url}\" alt=\"{$alt}\" class=\"max-h-40 rounded-lg border object-cover\" />"
                                    .$dims
                                    .'</div>'
                                );
                            })
                            ->columnSpanFull(),

                        SetebanImageField::upload('foto_original', 'unidades', required: false, label: 'Enviar / substituir foto')
                            ->columnSpanFull(),

                        Forms\Components\TextInput::make('foto_alt')
                            ->label('Texto alternativo da foto (acessibilidade)')
                            ->maxLength((int) config('seteban.images.alt_text_max_length', 255))
                            ->required(fn (Get $get, ?SetebanUnidade $record): bool => self::hasPhotoInForm($get, $record))
                            ->rules([
                                fn (Get $get, ?SetebanUnidade $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $record): void {
                                    $trimmed = trim((string) $value);
                                    $min = (int) config('seteban.images.alt_text_min_length', 5);

                                    if (self::hasPhotoInForm($get, $record) && $trimmed === '') {
                                        $fail('O texto alternativo da foto é obrigatório quando uma imagem é informada.');

                                        return;
                                    }

                                    if ($trimmed !== '' && mb_strlen($trimmed) < $min) {
                                        $fail("O texto alternativo deve ter pelo menos {$min} caracteres.");
                                    }
                                },
                            ])
                            ->helperText('Obrigatório sempre que a unidade possuir foto.')
                            ->columnSpanFull(),
                    ]),

                Forms\Components\Section::make('Exibição e Status')
                    ->schema([
                        Forms\Components\TextInput::make('ordem')
                            ->label('Ordem de exibição')
                            ->numeric()
                            ->minValue(0)
                            ->default(fn (): int => (int) (SetebanUnidade::query()->max('ordem') ?? 0) + 1)
                            ->helperText('Você também pode reordenar arrastando as linhas na listagem.'),

                        Forms\Components\Toggle::make('ativa')
                            ->label('Unidade ativa no site e na matrícula')
                            ->default(true)
                            ->inline(false)
                            ->helperText('Ao desativar, a unidade sai do site e do formulário de matrícula, mas continua aparecendo nas pré-inscrições antigas.'),
                    ])
                    ->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\ImageColumn::make('foto_caminho')
                    ->label('Foto')
                    ->disk((string) config('seteban.images.disk', 'seteban'))
                    ->getStateUsing(fn (SetebanUnidade $record): ?string => $record->fotoUrl())
                    ->square()
                    ->defaultImageUrl(null),

                Tables\Columns\TextColumn::make('ordem')
                    ->label('Ordem')
                    ->sortable(),

                Tables\Columns\TextColumn::make('nome')
                    ->label('Unidade')
                    ->description(fn (SetebanUnidade $record): string => $record->slug)
                    ->searchable(['nome', 'slug', 'igreja'])
                    ->sortable()
                    ->weight('medium'),

                Tables\Columns\TextColumn::make('tipo')
                    ->label('Tipo')
                    ->badge()
                    ->sortable(),

                Tables\Columns\TextColumn::make('cidade')
                    ->label('Cidade / UF')
                    ->formatStateUsing(fn (SetebanUnidade $record): string => "{$record->cidade}/{$record->uf}")
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('direcao')
                    ->label('Direção')
                    ->placeholder('—')
                    ->toggleable(),

                Tables\Columns\ToggleColumn::make('ativa')
                    ->label('Ativa')
                    ->sortable(),

                Tables\Columns\TextColumn::make('updated_at')
                    ->label('Atualizado em')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->reorderable('ordem')
            ->defaultSort('ordem')
            ->filters([
                Tables\Filters\SelectFilter::make('tipo')
                    ->label('Tipo')
                    ->options(SetebanUnidadeTipo::class),

                Tables\Filters\TernaryFilter::make('ativa')
                    ->label('Situação')
                    ->trueLabel('Ativas')
                    ->falseLabel('Inativas'),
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
            RelationManagers\HorariosRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSetebanUnidades::route('/'),
            'create' => Pages\CreateSetebanUnidade::route('/create'),
            'edit' => Pages\EditSetebanUnidade::route('/{record}/edit'),
        ];
    }

    private static function hasPhotoInForm(Get $get, ?SetebanUnidade $record): bool
    {
        $fotoOriginal = $get('foto_original');
        $hasUploadedPhoto = is_array($fotoOriginal)
            ? count(array_filter($fotoOriginal)) > 0
            : filled($fotoOriginal);

        $hasLegacyPhoto = $record !== null
            && filled($record->foto_caminho)
            && blank($record->foto_original);

        return $hasUploadedPhoto || $hasLegacyPhoto;
    }
}
