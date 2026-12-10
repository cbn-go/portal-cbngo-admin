<?php

namespace App\Models;

use App\Models\Concerns\TracksSetebanContent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Registro singleton (id = 1) com os dados de contato, destinos de e-mail,
 * redes sociais e link do portal do aluno do SETEBAN-GO.
 *
 * @property int $id
 * @property string $whatsapp_e164
 * @property string|null $telefone_fixo
 * @property string $email_secretaria
 * @property string $email_inscricoes
 * @property string $email_contato
 * @property string|null $horario_atendimento
 * @property string|null $instagram_url
 * @property string|null $facebook_url
 * @property string|null $youtube_url
 * @property string|null $portal_aluno_url
 * @property int|null $updated_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read User|null $updater
 */
class SetebanContato extends Model
{
    use TracksSetebanContent;

    public const SINGLETON_ID = 1;

    protected $table = 'seteban_contato';

    public $incrementing = false;

    protected $keyType = 'int';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'whatsapp_e164',
        'telefone_fixo',
        'email_secretaria',
        'email_inscricoes',
        'email_contato',
        'horario_atendimento',
        'instagram_url',
        'facebook_url',
        'youtube_url',
        'portal_aluno_url',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    /**
     * Valores atuais levantados em `cbn-go/site-seteban-go` (seo/config.json, config/app.php, unidades.json).
     *
     * @return array<string, mixed>
     */
    public static function defaultAttributes(): array
    {
        return [
            'whatsapp_e164' => '+5562981631570',
            'telefone_fixo' => null,
            'email_secretaria' => 'secretaria@setebango.com.br',
            'email_inscricoes' => 'secretaria@setebango.com.br',
            'email_contato' => 'secretaria@setebango.com.br',
            'horario_atendimento' => 'Segunda, terça e quinta, 19h–22h',
            'instagram_url' => 'https://www.instagram.com/seteban_go',
            'facebook_url' => 'https://www.facebook.com/setebango',
            'youtube_url' => null,
            'portal_aluno_url' => 'https://setebango.edumax.net.br/adm/',
        ];
    }

    public static function current(): self
    {
        $record = static::query()->find(self::SINGLETON_ID);

        if ($record !== null) {
            return $record;
        }

        return static::query()->create(self::defaultAttributes());
    }

    public static function isValidE164(string $value): bool
    {
        return preg_match('/^\+[1-9]\d{7,14}$/', trim($value)) === 1;
    }

    public static function isValidHttpsUrl(string $value): bool
    {
        $trimmed = trim($value);

        if (filter_var($trimmed, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        $scheme = parse_url($trimmed, PHP_URL_SCHEME);
        $host = parse_url($trimmed, PHP_URL_HOST);

        return is_string($scheme)
            && mb_strtolower($scheme) === 'https'
            && is_string($host)
            && $host !== '';
    }

    protected static function booted(): void
    {
        static::creating(function (self $contato): void {
            if (static::query()->where('id', self::SINGLETON_ID)->exists()) {
                throw new LogicException('A tabela seteban_contato aceita apenas um único registro.');
            }

            $contato->id = self::SINGLETON_ID;
        });

        static::saving(function (self $contato): void {
            $contato->whatsapp_e164 = trim((string) $contato->whatsapp_e164);
            $contato->telefone_fixo = filled($contato->telefone_fixo) ? trim((string) $contato->telefone_fixo) : null;
            $contato->email_secretaria = mb_strtolower(trim((string) $contato->email_secretaria));
            $contato->email_inscricoes = mb_strtolower(trim((string) $contato->email_inscricoes));
            $contato->email_contato = mb_strtolower(trim((string) $contato->email_contato));
            $contato->horario_atendimento = filled($contato->horario_atendimento) ? trim((string) $contato->horario_atendimento) : null;

            $errors = [];

            if (! self::isValidE164($contato->whatsapp_e164)) {
                $errors['whatsapp_e164'] = 'Informe o WhatsApp no formato internacional E.164 (ex.: +5562981631570).';
            }

            foreach (['email_secretaria', 'email_inscricoes', 'email_contato'] as $emailField) {
                $emailValue = (string) $contato->getAttribute($emailField);
                if (filter_var($emailValue, FILTER_VALIDATE_EMAIL) === false) {
                    $errors[$emailField] = 'Informe um endereço de e-mail válido.';
                }
            }

            foreach (['instagram_url', 'facebook_url', 'youtube_url', 'portal_aluno_url'] as $urlField) {
                $rawUrl = $contato->getAttribute($urlField);
                $trimmedUrl = is_string($rawUrl) ? trim($rawUrl) : '';

                if ($trimmedUrl === '') {
                    $contato->setAttribute($urlField, null);

                    continue;
                }

                $contato->setAttribute($urlField, $trimmedUrl);

                if (! self::isValidHttpsUrl($trimmedUrl)) {
                    $errors[$urlField] = 'Informe uma URL válida iniciada por https://.';
                }
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }
        });
    }
}
