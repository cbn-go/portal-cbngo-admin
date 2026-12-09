<?php

namespace App\Models;

use App\Enums\SetebanHorarioTipo;
use App\Enums\SetebanUnidadeTipo;
use App\Models\Concerns\TracksSetebanContent;
use App\Services\Seteban\SetebanImageService;
use Database\Factories\SetebanUnidadeFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Unidade (sede ou extensão) do SETEBAN-GO exibida no site público e no formulário de matrícula.
 *
 * @property int $id
 * @property string $slug
 * @property string $nome
 * @property SetebanUnidadeTipo $tipo
 * @property string|null $vinculada_a
 * @property string|null $igreja
 * @property string $logradouro
 * @property string|null $bairro
 * @property string $cidade
 * @property string $uf
 * @property string|null $cep
 * @property string|null $direcao
 * @property string|null $telefone
 * @property string|null $whatsapp
 * @property string|null $email
 * @property string|null $foto_caminho
 * @property string|null $foto_original
 * @property string|null $foto_alt
 * @property int|null $foto_largura
 * @property int|null $foto_altura
 * @property int $ordem
 * @property bool $ativa
 * @property int|null $updated_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read SetebanUnidade|null $unidadeVinculada
 * @property-read User|null $updater
 */
class SetebanUnidade extends Model
{
    /** @use HasFactory<SetebanUnidadeFactory> */
    use HasFactory;

    use TracksSetebanContent;

    /**
     * @var list<string>
     */
    public const UFS_BRASIL = [
        'AC', 'AL', 'AP', 'AM', 'BA', 'CE', 'DF', 'ES', 'GO',
        'MA', 'MT', 'MS', 'MG', 'PA', 'PB', 'PR', 'PE', 'PI',
        'RJ', 'RN', 'RS', 'RO', 'RR', 'SC', 'SP', 'SE', 'TO',
    ];

    protected $table = 'seteban_unidades';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'slug',
        'nome',
        'tipo',
        'vinculada_a',
        'igreja',
        'logradouro',
        'bairro',
        'cidade',
        'uf',
        'cep',
        'direcao',
        'telefone',
        'whatsapp',
        'email',
        'foto_caminho',
        'foto_original',
        'foto_alt',
        'foto_largura',
        'foto_altura',
        'ordem',
        'ativa',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tipo' => SetebanUnidadeTipo::class,
            'foto_largura' => 'integer',
            'foto_altura' => 'integer',
            'ordem' => 'integer',
            'ativa' => 'boolean',
            'updated_by' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $unidade): void {
            if (blank($unidade->slug) && filled($unidade->nome)) {
                $unidade->slug = Str::slug($unidade->nome);
            } else {
                $unidade->slug = Str::slug((string) $unidade->slug);
            }

            $unidade->uf = mb_strtoupper(trim((string) $unidade->uf));

            if ($unidade->vinculada_a === '' || $unidade->vinculada_a === $unidade->slug) {
                $unidade->vinculada_a = null;
            }

            if ($unidade->ordem === 0) {
                $maxOrdem = (int) (static::query()->max('ordem') ?? 0);
                $unidade->ordem = $maxOrdem + 1;
            }
        });

        static::updating(function (self $unidade): void {
            // O slug é imutável após criado (usado em URLs do site e nas pré-inscrições).
            if ($unidade->isDirty('slug')) {
                $unidade->slug = (string) $unidade->getOriginal('slug');
            }

            $unidade->uf = mb_strtoupper(trim((string) $unidade->uf));

            if ($unidade->vinculada_a === '' || $unidade->vinculada_a === $unidade->slug) {
                $unidade->vinculada_a = null;
            }
        });

        static::updated(function (self $unidade): void {
            $service = app(SetebanImageService::class);
            $oldCaminho = $unidade->getOriginal('foto_caminho');
            $oldOriginal = $unidade->getOriginal('foto_original');

            $toDelete = [];

            if (is_string($oldCaminho) && self::isManagedDiskPath($oldCaminho) && $oldCaminho !== $unidade->foto_caminho) {
                $toDelete[] = $oldCaminho;
            }

            if (is_string($oldOriginal) && self::isManagedDiskPath($oldOriginal) && $oldOriginal !== $unidade->foto_original) {
                $toDelete[] = $oldOriginal;
            }

            if ($toDelete !== []) {
                $service->disk()->delete(array_values(array_unique($toDelete)));
            }
        });

        static::deleted(function (self $unidade): void {
            $caminho = self::isManagedDiskPath($unidade->foto_caminho) ? $unidade->foto_caminho : null;
            $original = self::isManagedDiskPath($unidade->foto_original) ? $unidade->foto_original : null;

            app(SetebanImageService::class)->deleteFiles($caminho, $original);
        });
    }

    /**
     * @return BelongsTo<SetebanUnidade, $this>
     */
    public function unidadeVinculada(): BelongsTo
    {
        return $this->belongsTo(self::class, 'vinculada_a', 'slug');
    }

    /**
     * @return HasMany<SetebanUnidade, $this>
     */
    public function extensoesVinculadas(): HasMany
    {
        return $this->hasMany(self::class, 'vinculada_a', 'slug');
    }

    /**
     * @return HasMany<SetebanHorario, $this>
     */
    public function horarios(): HasMany
    {
        return $this->hasMany(SetebanHorario::class, 'unidade_id')
            ->orderBy('ordem')
            ->orderBy('hora_inicio')
            ->orderBy('id');
    }

    /**
     * @return HasMany<SetebanHorario, $this>
     */
    public function horariosAula(): HasMany
    {
        return $this->horarios()->where('tipo', SetebanHorarioTipo::AULA->value);
    }

    /**
     * @return HasMany<SetebanHorario, $this>
     */
    public function horariosAtendimento(): HasMany
    {
        return $this->horarios()->where('tipo', SetebanHorarioTipo::ATENDIMENTO->value);
    }

    /**
     * Resumo legível dos horários da unidade; nunca retorna vazio (fallback amigável).
     */
    public function resumoHorarios(?SetebanHorarioTipo $tipo = null): string
    {
        $query = match ($tipo) {
            SetebanHorarioTipo::AULA => $this->horariosAula(),
            SetebanHorarioTipo::ATENDIMENTO => $this->horariosAtendimento(),
            null => $this->horarios(),
        };

        $horarios = $query->get();

        if ($horarios->isEmpty()) {
            return SetebanHorario::MENSAGEM_SEM_HORARIO;
        }

        return $horarios
            ->map(fn (SetebanHorario $horario): string => $horario->descricaoCompleta())
            ->implode('; ');
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeAtivas(Builder $query): Builder
    {
        return $query->where('seteban_unidades.ativa', true)
            ->orderBy('seteban_unidades.ordem')
            ->orderBy('seteban_unidades.id');
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOrdenadas(Builder $query): Builder
    {
        return $query->orderBy('seteban_unidades.ordem')
            ->orderBy('seteban_unidades.id');
    }

    /**
     * Opções [slug => nome] apenas das unidades ativas (site e formulário de matrícula).
     *
     * @return array<string, string>
     */
    public static function opcoesAtivas(): array
    {
        /** @var array<string, string> $options */
        $options = static::query()
            ->ativas()
            ->pluck('nome', 'slug')
            ->all();

        return $options;
    }

    /**
     * Opções [slug => nome] de todas as unidades (ativas e inativas), preservando histórico de inscrições.
     *
     * @return array<string, string>
     */
    public static function opcoesTodas(): array
    {
        /** @var array<string, string> $options */
        $options = static::query()
            ->ordenadas()
            ->pluck('nome', 'slug')
            ->all();

        return $options;
    }

    /**
     * @return array<string, string>
     */
    public static function ufOptions(): array
    {
        return array_combine(self::UFS_BRASIL, self::UFS_BRASIL);
    }

    public function fotoUrl(): ?string
    {
        if (blank($this->foto_caminho)) {
            return null;
        }

        $caminho = (string) $this->foto_caminho;

        if (str_starts_with($caminho, '/') || str_starts_with($caminho, 'http://') || str_starts_with($caminho, 'https://')) {
            return $caminho;
        }

        return app(SetebanImageService::class)->publicUrl($caminho);
    }

    public static function isManagedDiskPath(?string $path): bool
    {
        return is_string($path)
            && $path !== ''
            && ! str_starts_with($path, '/')
            && ! str_starts_with($path, 'http://')
            && ! str_starts_with($path, 'https://');
    }
}
