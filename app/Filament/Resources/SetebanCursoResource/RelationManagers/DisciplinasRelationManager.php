<?php

namespace App\Filament\Resources\SetebanCursoResource\RelationManagers;

use App\Enums\SetebanDisciplinaTipo;
use App\Models\SetebanConteudoAuditLog;
use App\Models\SetebanConteudoVersao;
use App\Models\SetebanCurso;
use App\Models\SetebanDisciplina;
use App\Services\Seteban\SetebanGradeCsvImporter;
use Closure;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Disciplinas da grade curricular agrupadas por semestre, com reordenação e importação CSV com prévia.
 */
class DisciplinasRelationManager extends RelationManager
{
    protected static string $relationship = 'disciplinas';

    protected static ?string $title = 'Disciplinas (Grade Curricular)';

    protected static ?string $modelLabel = 'Disciplina';

    protected static ?string $pluralModelLabel = 'Disciplinas';

    protected static bool $isLazy = false;

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\TextInput::make('nome')
                    ->label('Nome da disciplina')
                    ->required()
                    ->maxLength(180)
                    ->columnSpanFull(),

                Forms\Components\Select::make('tipo')
                    ->label('Tipo')
                    ->options(SetebanDisciplinaTipo::class)
                    ->default(SetebanDisciplinaTipo::DISCIPLINA->value)
                    ->required()
                    ->native(false),

                Forms\Components\TextInput::make('semestre')
                    ->label('Semestre')
                    ->numeric()
                    ->integer()
                    ->minValue(1)
                    ->maxValue(16)
                    ->placeholder('A definir'),

                Forms\Components\TextInput::make('ordem')
                    ->label('Ordem')
                    ->numeric()
                    ->integer()
                    ->minValue(0)
                    ->default(function (): int {
                        /** @var SetebanCurso $curso */
                        $curso = $this->getOwnerRecord();

                        return (int) ($curso->disciplinas()->max('ordem') ?? 0) + 1;
                    }),

                Forms\Components\TextInput::make('carga_horaria')
                    ->label('Carga horária (horas)')
                    ->numeric()
                    ->integer()
                    ->minValue(1)
                    ->maxValue(2000)
                    ->suffix('h')
                    ->placeholder('A definir'),

                Forms\Components\Textarea::make('ementa')
                    ->label('Ementa')
                    ->rows(3)
                    ->columnSpanFull(),
            ])
            ->columns(2);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('nome')
            ->columns([
                Tables\Columns\TextColumn::make('ordem')
                    ->label('Ordem')
                    ->sortable(),

                Tables\Columns\TextColumn::make('nome')
                    ->label('Disciplina')
                    ->searchable()
                    ->weight('medium'),

                Tables\Columns\TextColumn::make('tipo')
                    ->label('Tipo')
                    ->badge(),

                Tables\Columns\TextColumn::make('semestre')
                    ->label('Semestre')
                    ->formatStateUsing(fn (?int $state): string => $state !== null ? "{$state}º Semestre" : 'A definir')
                    ->sortable(),

                Tables\Columns\TextColumn::make('carga_horaria')
                    ->label('Carga horária')
                    ->formatStateUsing(fn (?int $state): string => $state !== null ? "{$state} h" : '—')
                    ->sortable(),
            ])
            ->groups([
                Tables\Grouping\Group::make('semestre')
                    ->label('Semestre')
                    ->getTitleFromRecordUsing(fn (SetebanDisciplina $record): string => $record->semestre !== null ? "{$record->semestre}º Semestre" : 'Semestre a definir')
                    ->collapsible(),
            ])
            ->defaultGroup('semestre')
            ->reorderable('ordem')
            ->defaultSort('ordem')
            ->filters([
                Tables\Filters\SelectFilter::make('tipo')
                    ->label('Tipo')
                    ->options(SetebanDisciplinaTipo::class),
            ])
            ->headerActions([
                Tables\Actions\Action::make('importarCsv')
                    ->label('Importar CSV')
                    ->icon('heroicon-o-arrow-up-tray')
                    ->color('gray')
                    ->modalHeading('Importar grade curricular via CSV')
                    ->modalSubmitActionLabel('Confirmar importação')
                    ->steps([
                        Forms\Components\Wizard\Step::make('Arquivo CSV')
                            ->description('Envie o CSV no formato modelo-grade-coordenacao.csv (ordem;disciplina;semestre;carga_horaria;ementa).')
                            ->schema([
                                Forms\Components\FileUpload::make('arquivo_csv')
                                    ->label('Arquivo CSV da grade')
                                    ->required()
                                    ->storeFiles(false)
                                    ->acceptedFileTypes(['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel'])
                                    ->maxSize(2048)
                                    ->rules([
                                        fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                                            $content = self::extractCsvContent($value);

                                            if ($content === null) {
                                                $fail('Não foi possível ler o arquivo CSV enviado.');

                                                return;
                                            }

                                            $preview = app(SetebanGradeCsvImporter::class)->parse($content);

                                            if (! $preview->valido) {
                                                $motivos = array_map(
                                                    fn (array $erro): string => $erro['motivo'],
                                                    $preview->erros,
                                                );
                                                $fail(implode(' | ', $motivos));
                                            }
                                        },
                                    ]),

                                Forms\Components\Toggle::make('substituir_existentes')
                                    ->label('Substituir toda a grade atual deste curso')
                                    ->default(true)
                                    ->helperText('Desmarque para atualizar/mesclar disciplinas pela coluna ordem sem apagar as demais.'),
                            ]),

                        Forms\Components\Wizard\Step::make('Prévia e confirmação')
                            ->description('Revise as disciplinas encontradas antes de confirmar a gravação.')
                            ->schema([
                                Forms\Components\Placeholder::make('previa_csv')
                                    ->label('')
                                    ->content(function (Get $get): View {
                                        $content = self::extractCsvContent($get('arquivo_csv'));
                                        $preview = $content !== null
                                            ? app(SetebanGradeCsvImporter::class)->parse($content)
                                            : null;

                                        return view('filament.components.seteban-grade-csv-preview', [
                                            'preview' => $preview,
                                        ]);
                                    }),
                            ]),
                    ])
                    ->action(function (array $data): void {
                        $content = self::extractCsvContent($data['arquivo_csv'] ?? null);

                        if ($content === null) {
                            Notification::make()
                                ->title('Arquivo CSV inválido ou ilegível')
                                ->danger()
                                ->send();

                            return;
                        }

                        /** @var SetebanCurso $curso */
                        $curso = $this->getOwnerRecord();
                        $substituir = (bool) ($data['substituir_existentes'] ?? true);

                        $preview = app(SetebanGradeCsvImporter::class)->import(
                            curso: $curso,
                            csvContent: $content,
                            substituirExistentes: $substituir,
                            errorField: 'arquivo_csv',
                        );

                        Notification::make()
                            ->title('Grade importada com sucesso')
                            ->body(count($preview->disciplinas).' disciplinas processadas ('.$preview->cargaHorariaCalculada.' h somadas).')
                            ->success()
                            ->send();
                    }),

                Tables\Actions\CreateAction::make()->label('Adicionar disciplina'),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([]);
    }

    /**
     * @param  array<int|string>  $order
     */
    public function reorderTable(array $order): void
    {
        parent::reorderTable($order);

        if ($order === []) {
            return;
        }

        /** @var SetebanCurso $curso */
        $curso = $this->getOwnerRecord();
        $orderedIds = array_values(array_map('intval', $order));
        $userId = Auth::check() ? (int) Auth::id() : null;

        SetebanDisciplina::query()
            ->where('curso_id', $curso->id)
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
            'recurso' => 'seteban_disciplinas',
            'registro_id' => $orderedIds[0],
            'acao' => 'reordered',
            'user_id' => $userId,
            'valores_anteriores' => null,
            'valores_novos' => [
                'curso_id' => $curso->id,
                'ordem_ids' => $orderedIds,
            ],
            'ip' => $ip,
            'user_agent' => $userAgent,
            'created_at' => now(),
        ]);

        SetebanConteudoVersao::bump('seteban_disciplinas', $userId);
    }

    private static function extractCsvContent(mixed $fileState): ?string
    {
        if (is_array($fileState)) {
            $fileState = reset($fileState);
        }

        if ($fileState instanceof TemporaryUploadedFile || $fileState instanceof UploadedFile) {
            return (string) $fileState->getContent();
        }

        if (is_string($fileState) && $fileState !== '') {
            if (is_file($fileState)) {
                $content = @file_get_contents($fileState);

                return is_string($content) ? $content : null;
            }

            if (Storage::disk('local')->exists($fileState)) {
                return (string) Storage::disk('local')->get($fileState);
            }
        }

        return null;
    }
}
