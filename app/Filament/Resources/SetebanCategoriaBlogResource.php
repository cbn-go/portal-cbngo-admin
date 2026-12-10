<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SetebanCategoriaBlogResource\Pages;
use App\Models\SetebanCategoriaBlog;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Str;

/**
 * Cadastro de categorias do Blog do SETEBAN-GO no grupo "SETEBAN — Site".
 */
class SetebanCategoriaBlogResource extends Resource
{
    protected static ?string $model = SetebanCategoriaBlog::class;

    protected static ?string $navigationIcon = 'heroicon-o-tag';

    protected static ?string $navigationGroup = 'SETEBAN — Site';

    protected static ?string $navigationLabel = 'Categorias do Blog';

    protected static ?string $modelLabel = 'Categoria do Blog';

    protected static ?string $pluralModelLabel = 'Categorias do Blog';

    protected static ?string $slug = 'seteban/site/blog-categorias';

    protected static ?int $navigationSort = 55;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $recordTitleAttribute = 'nome';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Categoria')
                    ->schema([
                        Forms\Components\TextInput::make('nome')
                            ->label('Nome')
                            ->required()
                            ->maxLength(80)
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (string $operation, ?string $state, Set $set, Get $get): void {
                                if ($operation === 'create' && blank($get('slug')) && filled($state)) {
                                    $set('slug', Str::slug($state));
                                }
                            })
                            ->placeholder('Ex.: Formaturas'),

                        Forms\Components\TextInput::make('slug')
                            ->label('Slug')
                            ->required()
                            ->maxLength(80)
                            ->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')
                            ->unique(SetebanCategoriaBlog::class, 'slug', ignoreRecord: true)
                            ->placeholder('Ex.: formaturas'),

                        Forms\Components\TextInput::make('ordem')
                            ->label('Ordem de exibição')
                            ->numeric()
                            ->minValue(0)
                            ->default(fn (): int => (int) (SetebanCategoriaBlog::query()->max('ordem') ?? 0) + 1)
                            ->helperText('Você também pode arrastar as linhas na listagem para reordenar.'),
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
                    ->label('Categoria')
                    ->description(fn (SetebanCategoriaBlog $record): string => $record->slug)
                    ->searchable(['nome', 'slug'])
                    ->sortable()
                    ->weight('medium'),

                Tables\Columns\TextColumn::make('posts_count')
                    ->label('Postagens')
                    ->counts('posts')
                    ->sortable(),

                Tables\Columns\TextColumn::make('updated_at')
                    ->label('Atualizado em')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->reorderable('ordem')
            ->defaultSort('ordem')
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSetebanCategoriasBlog::route('/'),
            'create' => Pages\CreateSetebanCategoriaBlog::route('/create'),
            'edit' => Pages\EditSetebanCategoriaBlog::route('/{record}/edit'),
        ];
    }
}
