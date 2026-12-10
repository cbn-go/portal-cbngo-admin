<?php

namespace App\Filament\Resources;

use App\Enums\SetebanPostStatus;
use App\Filament\Resources\SetebanPostResource\Pages;
use App\Filament\Support\SetebanImageField;
use App\Models\SetebanCategoriaBlog;
use App\Models\SetebanPost;
use Closure;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * Cadastro e gerenciamento de postagens do Blog do SETEBAN-GO no grupo "SETEBAN — Site".
 */
class SetebanPostResource extends Resource
{
    protected static ?string $model = SetebanPost::class;

    protected static ?string $navigationIcon = 'heroicon-o-newspaper';

    protected static ?string $navigationGroup = 'SETEBAN — Site';

    protected static ?string $navigationLabel = 'Blog';

    protected static ?string $modelLabel = 'Postagem';

    protected static ?string $pluralModelLabel = 'Postagens';

    protected static ?string $slug = 'seteban/site/blog';

    protected static ?int $navigationSort = 50;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $recordTitleAttribute = 'titulo';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Conteúdo da Postagem')
                    ->description('Título, identificação na URL, resumo e corpo do texto (HTML sanitizado automaticamente).')
                    ->schema([
                        Forms\Components\TextInput::make('titulo')
                            ->label('Título')
                            ->required()
                            ->maxLength(200)
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (string $operation, ?string $state, Set $set, Get $get): void {
                                if ($operation === 'create' && blank($get('slug')) && filled($state)) {
                                    $set('slug', Str::slug($state));
                                }
                            })
                            ->placeholder('Ex.: Aula Inaugural 2027 no SETEBAN-GO')
                            ->columnSpanFull(),

                        Forms\Components\TextInput::make('slug')
                            ->label('Slug (URL da postagem)')
                            ->required()
                            ->maxLength(200)
                            ->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')
                            ->unique(SetebanPost::class, 'slug', ignoreRecord: true)
                            ->disabled(fn (?SetebanPost $record): bool => $record !== null && $record->foiPublicada())
                            ->dehydrated(fn (?SetebanPost $record): bool => $record === null || ! $record->foiPublicada())
                            ->placeholder('Ex.: aula-inaugural-2027')
                            ->helperText(fn (?SetebanPost $record): string => $record !== null && $record->foiPublicada()
                                ? 'Bloqueado após a publicação para preservar links e SEO.'
                                : 'Editável enquanto a postagem estiver em rascunho.'),

                        Forms\Components\Select::make('categoria_id')
                            ->label('Categoria')
                            ->relationship(
                                name: 'categoria',
                                titleAttribute: 'nome',
                                modifyQueryUsing: fn (Builder $query): Builder => $query->orderBy('ordem')->orderBy('nome'),
                            )
                            ->searchable()
                            ->preload()
                            ->placeholder('Sem categoria')
                            ->native(false),

                        Forms\Components\TextInput::make('autor_nome')
                            ->label('Autor exibido')
                            ->required()
                            ->maxLength(150)
                            ->default('Secretaria SETEBAN-GO')
                            ->placeholder('Ex.: Coordenação Acadêmica')
                            ->columnSpanFull(),

                        Forms\Components\Textarea::make('resumo')
                            ->label('Resumo (chamada da listagem)')
                            ->rows(3)
                            ->maxLength(SetebanPost::RESUMO_MAX)
                            ->helperText('Opcional. Máximo de '.SetebanPost::RESUMO_MAX.' caracteres.')
                            ->columnSpanFull(),

                        Forms\Components\RichEditor::make('corpo')
                            ->label('Corpo da postagem')
                            ->required()
                            ->fileAttachmentsDisk((string) config('seteban.images.disk', 'seteban'))
                            ->fileAttachmentsDirectory('blog/corpo')
                            ->fileAttachmentsVisibility('public')
                            ->toolbarButtons([
                                'h2',
                                'h3',
                                'bold',
                                'italic',
                                'underline',
                                'strike',
                                'link',
                                'bulletList',
                                'orderedList',
                                'blockquote',
                                'attachFiles',
                                'undo',
                                'redo',
                            ])
                            ->helperText('Scripts e atributos inseguros são removidos automaticamente ao salvar. Apenas vídeos incorporados do YouTube via HTTPS são mantidos.')
                            ->columnSpanFull(),
                    ])
                    ->columns(2),

                Forms\Components\Section::make('Imagem de Capa')
                    ->description('Opcional. Ao enviar uma capa, o texto alternativo é obrigatório e uma versão WebP otimizada (até 1600 px) é gerada no disco `seteban`.')
                    ->schema([
                        Forms\Components\Placeholder::make('capa_atual_preview')
                            ->label('Prévia da capa atual')
                            ->visible(fn (?SetebanPost $record): bool => $record !== null && filled($record->capa_caminho))
                            ->content(function (?SetebanPost $record): HtmlString {
                                if ($record === null || blank($record->capa_caminho)) {
                                    return new HtmlString('—');
                                }

                                $url = e((string) $record->capaUrl());
                                $alt = e((string) ($record->capa_alt ?? $record->titulo));
                                $dims = ($record->capa_largura !== null && $record->capa_altura !== null)
                                    ? "<span class=\"text-xs text-gray-500\">{$record->capa_largura} × {$record->capa_altura} px</span>"
                                    : '';

                                return new HtmlString(
                                    '<div class="flex flex-col gap-1">'
                                    ."<img src=\"{$url}\" alt=\"{$alt}\" class=\"max-h-40 rounded-lg border object-cover\" />"
                                    .$dims
                                    .'</div>'
                                );
                            })
                            ->columnSpanFull(),

                        SetebanImageField::upload('capa_original', 'blog/capas', required: false, label: 'Enviar / substituir capa')
                            ->columnSpanFull(),

                        Forms\Components\TextInput::make('capa_alt')
                            ->label('Texto alternativo da capa (acessibilidade)')
                            ->maxLength((int) config('seteban.images.alt_text_max_length', 255))
                            ->required(fn (Get $get, ?SetebanPost $record): bool => self::hasCoverInForm($get, $record))
                            ->rules([
                                fn (Get $get, ?SetebanPost $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $record): void {
                                    $trimmed = trim((string) $value);
                                    $min = (int) config('seteban.images.alt_text_min_length', 5);

                                    if (self::hasCoverInForm($get, $record) && $trimmed === '') {
                                        $fail('O texto alternativo da capa é obrigatório quando uma imagem é informada.');

                                        return;
                                    }

                                    if ($trimmed !== '' && mb_strlen($trimmed) < $min) {
                                        $fail("O texto alternativo deve ter pelo menos {$min} caracteres.");
                                    }
                                },
                            ])
                            ->helperText('Obrigatório sempre que a postagem possuir imagem de capa.')
                            ->columnSpanFull(),
                    ]),

                Forms\Components\Section::make('Publicação e Agendamento')
                    ->schema([
                        Forms\Components\Select::make('status')
                            ->label('Status')
                            ->options(SetebanPostStatus::class)
                            ->default(SetebanPostStatus::RASCUNHO->value)
                            ->required()
                            ->live()
                            ->native(false),

                        Forms\Components\DateTimePicker::make('publicado_em')
                            ->label('Data e hora de publicação')
                            ->seconds(false)
                            ->displayFormat('d/m/Y H:i')
                            ->required(fn (Get $get): bool => self::isScheduledStatus($get('status')))
                            ->helperText('Obrigatória quando o status for "Agendado". Para "Publicado", se deixada em branco, usa a data/hora atual.'),

                        Forms\Components\Toggle::make('destaque_home')
                            ->label('Destacar na página inicial do site')
                            ->default(false)
                            ->inline(false)
                            ->columnSpanFull(),
                    ])
                    ->columns(2),

                Forms\Components\Section::make('SEO (Opcional)')
                    ->description('Personalize como a postagem aparece em buscadores e compartilhamentos. Se em branco, o site usa o título e o resumo.')
                    ->schema([
                        Forms\Components\TextInput::make('seo_titulo')
                            ->label('Título SEO')
                            ->maxLength(SetebanPost::SEO_TITULO_MAX)
                            ->helperText('Máximo de '.SetebanPost::SEO_TITULO_MAX.' caracteres.'),

                        Forms\Components\Textarea::make('seo_descricao')
                            ->label('Descrição SEO')
                            ->rows(2)
                            ->maxLength(SetebanPost::SEO_DESCRICAO_MAX)
                            ->helperText('Máximo de '.SetebanPost::SEO_DESCRICAO_MAX.' caracteres.'),
                    ])
                    ->collapsed(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\ImageColumn::make('capa_caminho')
                    ->label('Capa')
                    ->disk((string) config('seteban.images.disk', 'seteban'))
                    ->getStateUsing(fn (SetebanPost $record): ?string => $record->capaUrl())
                    ->square()
                    ->defaultImageUrl(null),

                Tables\Columns\TextColumn::make('titulo')
                    ->label('Postagem')
                    ->description(fn (SetebanPost $record): string => $record->slug)
                    ->searchable(['titulo', 'slug', 'autor_nome'])
                    ->sortable()
                    ->weight('medium')
                    ->wrap(),

                Tables\Columns\TextColumn::make('categoria.nome')
                    ->label('Categoria')
                    ->badge()
                    ->color('gray')
                    ->placeholder('Sem categoria')
                    ->sortable(),

                Tables\Columns\TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->sortable(),

                Tables\Columns\TextColumn::make('publicado_em')
                    ->label('Publicação')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('—')
                    ->sortable(),

                Tables\Columns\IconColumn::make('destaque_home')
                    ->label('Destaque')
                    ->boolean()
                    ->sortable(),

                Tables\Columns\TextColumn::make('autor_nome')
                    ->label('Autor')
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('updated_at')
                    ->label('Atualizado em')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label('Status')
                    ->options(SetebanPostStatus::class),

                Tables\Filters\SelectFilter::make('categoria_id')
                    ->label('Categoria')
                    ->options(fn (): array => SetebanCategoriaBlog::query()
                        ->ordenadas()
                        ->pluck('nome', 'id')
                        ->all()),

                Tables\Filters\TernaryFilter::make('destaque_home')
                    ->label('Destaque na home')
                    ->trueLabel('Em destaque')
                    ->falseLabel('Normais'),
            ])
            ->actions([
                Tables\Actions\Action::make('preview')
                    ->label('Pré-visualizar')
                    ->icon('heroicon-o-eye')
                    ->color('gray')
                    ->url(fn (SetebanPost $record): string => $record->previewUrl(), shouldOpenInNewTab: true),
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSetebanPosts::route('/'),
            'create' => Pages\CreateSetebanPost::route('/create'),
            'edit' => Pages\EditSetebanPost::route('/{record}/edit'),
        ];
    }

    private static function isScheduledStatus(mixed $status): bool
    {
        if ($status instanceof SetebanPostStatus) {
            return $status === SetebanPostStatus::AGENDADO;
        }

        return is_string($status) && SetebanPostStatus::tryFrom($status) === SetebanPostStatus::AGENDADO;
    }

    private static function hasCoverInForm(Get $get, ?SetebanPost $record): bool
    {
        $capaOriginal = $get('capa_original');
        $hasUploadedCover = is_array($capaOriginal)
            ? count(array_filter($capaOriginal)) > 0
            : filled($capaOriginal);

        $hasLegacyCover = $record !== null
            && filled($record->capa_caminho)
            && blank($record->capa_original);

        return $hasUploadedCover || $hasLegacyCover;
    }
}
