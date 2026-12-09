<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SetebanMidiaResource\Pages;
use App\Filament\Support\SetebanImageField;
use App\Models\SetebanMidia;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/**
 * Biblioteca de imagens do site SETEBAN-GO no grupo "SETEBAN — Site".
 */
class SetebanMidiaResource extends Resource
{
    protected static ?string $model = SetebanMidia::class;

    protected static ?string $navigationIcon = 'heroicon-o-photo';

    protected static ?string $navigationGroup = 'SETEBAN — Site';

    protected static ?string $navigationLabel = 'Imagens do Site';

    protected static ?string $modelLabel = 'Imagem do Site';

    protected static ?string $pluralModelLabel = 'Imagens do Site';

    protected static ?string $slug = 'seteban/site/midias';

    protected static ?int $navigationSort = 90;

    protected static bool $hasTitleCaseModelLabel = false;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Arquivo & Acessibilidade')
                    ->description('Envie imagens em JPG, PNG ou WebP. Uma versão redimensionada (até 1600 px) será gravada no disco público dedicado do SETEBAN-GO.')
                    ->schema([
                        Forms\Components\TextInput::make('titulo')
                            ->label('Título interno')
                            ->maxLength(150)
                            ->placeholder('Ex.: Fachada da Sede em Goiânia'),

                        Forms\Components\Select::make('pasta')
                            ->label('Categoria')
                            ->options(SetebanMidia::pastaOptions())
                            ->default('geral')
                            ->required()
                            ->native(false),

                        SetebanImageField::upload('caminho_original', 'midias', required: true, label: 'Arquivo de imagem')
                            ->columnSpanFull(),

                        SetebanImageField::altText('texto_alternativo', required: true)
                            ->columnSpanFull(),
                    ])
                    ->columns(2),

                Forms\Components\Section::make('Metadados da Versão Publicada')
                    ->visibleOn('edit')
                    ->schema([
                        Forms\Components\Placeholder::make('dimensoes')
                            ->label('Dimensões finais')
                            ->content(fn (?SetebanMidia $record): string => $record !== null ? "{$record->largura} × {$record->altura} px" : '—'),

                        Forms\Components\Placeholder::make('url_publica')
                            ->label('URL pública estável')
                            ->content(fn (?SetebanMidia $record): string => $record !== null ? $record->urlPublica() : '—'),
                    ])
                    ->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\ImageColumn::make('caminho')
                    ->label('Prévia')
                    ->disk((string) config('seteban.images.disk', 'seteban'))
                    ->square(),

                Tables\Columns\TextColumn::make('titulo')
                    ->label('Título')
                    ->placeholder('Sem título')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('pasta')
                    ->label('Categoria')
                    ->formatStateUsing(fn (string $state): string => SetebanMidia::pastaOptions()[$state] ?? $state)
                    ->badge()
                    ->color('info')
                    ->sortable(),

                Tables\Columns\TextColumn::make('texto_alternativo')
                    ->label('Texto alternativo')
                    ->limit(50)
                    ->searchable(),

                Tables\Columns\TextColumn::make('largura')
                    ->label('Dimensões')
                    ->formatStateUsing(fn (SetebanMidia $record): string => "{$record->largura}×{$record->altura} px")
                    ->sortable(),

                Tables\Columns\TextColumn::make('updated_at')
                    ->label('Atualizado em')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->defaultSort('updated_at', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('pasta')
                    ->label('Categoria')
                    ->options(SetebanMidia::pastaOptions()),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSetebanMidias::route('/'),
            'create' => Pages\CreateSetebanMidia::route('/create'),
            'edit' => Pages\EditSetebanMidia::route('/{record}/edit'),
        ];
    }
}
