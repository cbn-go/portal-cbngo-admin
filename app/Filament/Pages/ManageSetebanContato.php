<?php

namespace App\Filament\Pages;

use App\Models\SetebanContato;
use App\Models\User;
use Closure;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

/**
 * Página de configurações singleton "Contato do SETEBAN" no grupo "SETEBAN — Site".
 *
 * @property Form $form
 */
class ManageSetebanContato extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-phone';

    protected static ?string $navigationGroup = 'SETEBAN — Site';

    protected static ?string $navigationLabel = 'Contato do SETEBAN';

    protected static ?string $title = 'Contato do SETEBAN';

    protected static ?string $slug = 'seteban/site/contato';

    protected static ?int $navigationSort = 40;

    protected static string $view = 'filament.pages.manage-seteban-contato';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = auth()->user();

        return $user !== null && $user->canSetebanSiteAction('contato', 'view');
    }

    public function mount(): void
    {
        $contato = SetebanContato::current();
        $this->form->fill($contato->attributesToArray());
    }

    public function form(Form $form): Form
    {
        $contato = SetebanContato::current();

        return $form
            ->schema([
                Forms\Components\Section::make('Canais da Secretaria')
                    ->description('Dados exibidos no cabeçalho, rodapé, botão de WhatsApp, página /contato e JSON-LD (contactPoint).')
                    ->schema([
                        Forms\Components\TextInput::make('whatsapp_e164')
                            ->label('WhatsApp da secretaria (E.164)')
                            ->required()
                            ->maxLength(20)
                            ->placeholder('+5562981631570')
                            ->rules([
                                fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                                    if (! SetebanContato::isValidE164((string) $value)) {
                                        $fail('Informe o WhatsApp no formato internacional E.164 (ex.: +5562981631570, sem espaços ou parênteses).');
                                    }
                                },
                            ])
                            ->helperText('Formato internacional E.164 obrigatório: +55 seguido de DDD e número (ex.: +5562981631570).'),

                        Forms\Components\TextInput::make('telefone_fixo')
                            ->label('Telefone fixo (opcional)')
                            ->tel()
                            ->mask('(99) 9999-9999')
                            ->maxLength(20)
                            ->placeholder('(62) 3284-2899'),

                        Forms\Components\TextInput::make('email_secretaria')
                            ->label('E-mail público da secretaria')
                            ->email()
                            ->required()
                            ->maxLength(190)
                            ->placeholder('secretaria@setebango.com.br'),

                        Forms\Components\TextInput::make('horario_atendimento')
                            ->label('Horário geral de atendimento')
                            ->maxLength(200)
                            ->placeholder('Segunda, terça e quinta, 19h–22h'),
                    ])
                    ->columns(2),

                Forms\Components\Section::make('E-mails de Destino dos Formulários')
                    ->description('Atenção: alterar os e-mails de destino muda imediatamente para onde vão as pré-inscrições e mensagens enviadas pelo site. Toda alteração fica registrada na auditoria.')
                    ->icon('heroicon-o-exclamation-triangle')
                    ->iconColor('warning')
                    ->schema([
                        Forms\Components\TextInput::make('email_inscricoes')
                            ->label('E-mail que recebe as pré-inscrições')
                            ->email()
                            ->required()
                            ->maxLength(190)
                            ->placeholder('secretaria@setebango.com.br')
                            ->helperText('Destino das notificações do formulário de matrícula.'),

                        Forms\Components\TextInput::make('email_contato')
                            ->label('E-mail que recebe o formulário de contato')
                            ->email()
                            ->required()
                            ->maxLength(190)
                            ->placeholder('secretaria@setebango.com.br')
                            ->helperText('Destino das mensagens enviadas em /contato.'),
                    ])
                    ->columns(2),

                Forms\Components\Section::make('Redes Sociais e Portal do Aluno')
                    ->description('Links públicos exibidos no site e no JSON-LD (sameAs). Todos devem usar https://.')
                    ->schema([
                        $this->httpsUrlInput('instagram_url', 'Instagram (opcional)', 'https://www.instagram.com/seteban_go'),
                        $this->httpsUrlInput('facebook_url', 'Facebook (opcional)', 'https://www.facebook.com/setebango'),
                        $this->httpsUrlInput('youtube_url', 'YouTube (opcional)', 'https://www.youtube.com/@setebango'),
                        $this->httpsUrlInput('portal_aluno_url', 'Portal do aluno (opcional)', 'https://setebango.edumax.net.br/adm/'),
                    ])
                    ->columns(2),

                Forms\Components\Section::make('Auditoria')
                    ->schema([
                        Forms\Components\Placeholder::make('ultima_alteracao')
                            ->label('Registro de Modificações')
                            ->content(function () use ($contato): string {
                                if ($contato->updater !== null) {
                                    return "Última alteração por {$contato->updater->name} em ".$contato->updated_at->format('d/m/Y \à\s H:i');
                                }

                                return 'Última alteração em '.$contato->updated_at->format('d/m/Y \à\s H:i');
                            }),
                    ]),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        /** @var User|null $user */
        $user = auth()->user();

        abort_unless($user !== null && $user->canSetebanSiteAction('contato', 'update'), 403);

        $state = $this->form->getState();
        $contato = SetebanContato::current();
        $contato->update($state);

        Notification::make()
            ->title('Contato do SETEBAN atualizado')
            ->body('As alterações foram salvas e registradas na auditoria.')
            ->success()
            ->send();
    }

    /**
     * @return array<int, Action>
     */
    protected function getFormActions(): array
    {
        return [
            Action::make('save')
                ->label('Salvar alterações')
                ->icon('heroicon-o-check')
                ->submit('save'),
        ];
    }

    private function httpsUrlInput(string $name, string $label, string $placeholder): Forms\Components\TextInput
    {
        return Forms\Components\TextInput::make($name)
            ->label($label)
            ->maxLength(255)
            ->placeholder($placeholder)
            ->rules([
                fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                    $trimmed = trim((string) $value);

                    if ($trimmed !== '' && ! SetebanContato::isValidHttpsUrl($trimmed)) {
                        $fail('Informe uma URL válida iniciada obrigatoriamente por https://.');
                    }
                },
            ]);
    }
}
