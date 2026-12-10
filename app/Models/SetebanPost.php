<?php

namespace App\Models;

use App\Enums\SetebanPostStatus;
use App\Models\Concerns\TracksSetebanContent;
use App\Services\Seteban\SetebanBlogHtmlSanitizer;
use App\Services\Seteban\SetebanImageService;
use App\Services\Seteban\SetebanPostPreviewSigner;
use Carbon\CarbonInterface;
use Database\Factories\SetebanPostFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Postagem do Blog do SETEBAN-GO (rascunho, agendado ou publicado).
 *
 * @property int $id
 * @property int|null $categoria_id
 * @property string $titulo
 * @property string $slug
 * @property string|null $resumo
 * @property string $corpo
 * @property string|null $capa_caminho
 * @property string|null $capa_original
 * @property string|null $capa_alt
 * @property int|null $capa_largura
 * @property int|null $capa_altura
 * @property string $autor_nome
 * @property SetebanPostStatus $status
 * @property Carbon|null $publicado_em
 * @property Carbon|null $primeira_publicacao_em
 * @property string|null $seo_titulo
 * @property string|null $seo_descricao
 * @property bool $destaque_home
 * @property int|null $updated_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read SetebanCategoriaBlog|null $categoria
 * @property-read User|null $updater
 */
class SetebanPost extends Model
{
    /** @use HasFactory<SetebanPostFactory> */
    use HasFactory;

    use TracksSetebanContent;

    public const RESUMO_MAX = 160;

    public const SEO_TITULO_MAX = 60;

    public const SEO_DESCRICAO_MAX = 155;

    protected $table = 'seteban_posts';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'categoria_id',
        'titulo',
        'slug',
        'resumo',
        'corpo',
        'capa_caminho',
        'capa_original',
        'capa_alt',
        'capa_largura',
        'capa_altura',
        'autor_nome',
        'status',
        'publicado_em',
        'primeira_publicacao_em',
        'seo_titulo',
        'seo_descricao',
        'destaque_home',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'categoria_id' => 'integer',
            'capa_largura' => 'integer',
            'capa_altura' => 'integer',
            'status' => SetebanPostStatus::class,
            'publicado_em' => 'datetime',
            'primeira_publicacao_em' => 'datetime',
            'destaque_home' => 'boolean',
            'updated_by' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $post): void {
            if (blank($post->slug) && filled($post->titulo)) {
                $post->slug = Str::slug($post->titulo);
            } else {
                $post->slug = Str::slug((string) $post->slug);
            }
        });

        static::saving(function (self $post): void {
            $post->titulo = trim((string) $post->titulo);
            $post->slug = Str::slug((string) $post->slug);
            $post->resumo = filled($post->resumo) ? trim((string) $post->resumo) : null;
            $post->seo_titulo = filled($post->seo_titulo) ? trim((string) $post->seo_titulo) : null;
            $post->seo_descricao = filled($post->seo_descricao) ? trim((string) $post->seo_descricao) : null;
            $post->autor_nome = trim((string) $post->autor_nome);
            $post->corpo = app(SetebanBlogHtmlSanitizer::class)->sanitize((string) $post->corpo);

            $errors = [];

            if ($post->resumo !== null && mb_strlen($post->resumo) > self::RESUMO_MAX) {
                $errors['resumo'] = 'O resumo deve ter no máximo '.self::RESUMO_MAX.' caracteres.';
            }

            if ($post->seo_titulo !== null && mb_strlen($post->seo_titulo) > self::SEO_TITULO_MAX) {
                $errors['seo_titulo'] = 'O título de SEO deve ter no máximo '.self::SEO_TITULO_MAX.' caracteres.';
            }

            if ($post->seo_descricao !== null && mb_strlen($post->seo_descricao) > self::SEO_DESCRICAO_MAX) {
                $errors['seo_descricao'] = 'A descrição de SEO deve ter no máximo '.self::SEO_DESCRICAO_MAX.' caracteres.';
            }

            if ($post->status === SetebanPostStatus::AGENDADO && $post->publicado_em === null) {
                $errors['publicado_em'] = 'Informe a data e hora de publicação para agendar a postagem.';
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            if ($post->status === SetebanPostStatus::PUBLICADO) {
                if ($post->publicado_em === null) {
                    $post->publicado_em = now();
                }

                if ($post->primeira_publicacao_em === null) {
                    $post->primeira_publicacao_em = $post->publicado_em;
                }
            } elseif (
                $post->status === SetebanPostStatus::AGENDADO
                && $post->publicado_em !== null
                && $post->publicado_em->lte(now())
                && $post->primeira_publicacao_em === null
            ) {
                $post->primeira_publicacao_em = $post->publicado_em;
            }
        });

        static::updated(function (self $post): void {
            // Registra redirecionamento se um post já publicado teve o slug alterado
            $oldSlug = $post->getOriginal('slug');
            $originalPrimeiraPublicacao = $post->getOriginal('primeira_publicacao_em');
            $originalStatus = $post->getOriginal('status');
            $wasPublished = $originalPrimeiraPublicacao !== null
                || $originalStatus === SetebanPostStatus::PUBLICADO
                || $originalStatus === SetebanPostStatus::PUBLICADO->value;

            if ($wasPublished && is_string($oldSlug) && $oldSlug !== '' && $oldSlug !== $post->slug) {
                // Remove eventual redirecionamento apontando para o novo slug (previne loop A -> B -> A)
                SetebanPostRedirecionamento::query()
                    ->where('slug_antigo', $post->slug)
                    ->delete();

                SetebanPostRedirecionamento::query()->updateOrCreate(
                    ['slug_antigo' => $oldSlug],
                    [
                        'post_id' => $post->id,
                        'created_at' => now(),
                    ],
                );
            }

            // Limpa arquivos antigos de capa substituídos no disco `seteban`
            $service = app(SetebanImageService::class);
            $oldCaminho = $post->getOriginal('capa_caminho');
            $oldOriginal = $post->getOriginal('capa_original');
            $toDelete = [];

            if (is_string($oldCaminho) && SetebanUnidade::isManagedDiskPath($oldCaminho) && $oldCaminho !== $post->capa_caminho) {
                $toDelete[] = $oldCaminho;
            }

            if (is_string($oldOriginal) && SetebanUnidade::isManagedDiskPath($oldOriginal) && $oldOriginal !== $post->capa_original) {
                $toDelete[] = $oldOriginal;
            }

            if ($toDelete !== []) {
                $service->disk()->delete(array_values(array_unique($toDelete)));
            }
        });

        static::deleted(function (self $post): void {
            $caminho = SetebanUnidade::isManagedDiskPath($post->capa_caminho) ? $post->capa_caminho : null;
            $original = SetebanUnidade::isManagedDiskPath($post->capa_original) ? $post->capa_original : null;

            app(SetebanImageService::class)->deleteFiles($caminho, $original);
        });
    }

    /**
     * @return BelongsTo<SetebanCategoriaBlog, $this>
     */
    public function categoria(): BelongsTo
    {
        return $this->belongsTo(SetebanCategoriaBlog::class, 'categoria_id');
    }

    /**
     * @return HasMany<SetebanPostRedirecionamento, $this>
     */
    public function redirecionamentos(): HasMany
    {
        return $this->hasMany(SetebanPostRedirecionamento::class, 'post_id');
    }

    public function foiPublicada(?CarbonInterface $agora = null): bool
    {
        return $this->primeira_publicacao_em !== null || $this->isVisivelNoSite($agora);
    }

    public function isVisivelNoSite(?CarbonInterface $agora = null): bool
    {
        if ($this->status === SetebanPostStatus::PUBLICADO) {
            return true;
        }

        if ($this->status === SetebanPostStatus::AGENDADO && $this->publicado_em !== null) {
            return $this->publicado_em->lte($agora ?? now());
        }

        return false;
    }

    /**
     * Regra canônica de exibição no site público:
     * `status = 'publicado' OR (status = 'agendado' AND publicado_em <= agora)`.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeVisiveisNoSite(Builder $query, ?CarbonInterface $agora = null): Builder
    {
        $now = $agora ?? now();

        return $query->where(function (Builder $subQuery) use ($now): void {
            $subQuery->where('seteban_posts.status', SetebanPostStatus::PUBLICADO->value)
                ->orWhere(function (Builder $scheduled) use ($now): void {
                    $scheduled->where('seteban_posts.status', SetebanPostStatus::AGENDADO->value)
                        ->whereNotNull('seteban_posts.publicado_em')
                        ->where('seteban_posts.publicado_em', '<=', $now);
                });
        });
    }

    /**
     * Resolve uma URL pública `/blog/{slug}` respeitando visibilidade e redirecionamentos de slugs antigos.
     * Rascunhos e agendados futuros nunca são retornados sem link assinado de prévia.
     *
     * @phpstan-impure
     *
     * @return array{post: ?self, redirect_to: ?string}
     */
    public static function resolverParaSite(string $slug, ?CarbonInterface $agora = null): array
    {
        $post = static::query()
            ->visiveisNoSite($agora)
            ->where('slug', $slug)
            ->first();

        if ($post !== null) {
            return ['post' => $post, 'redirect_to' => null];
        }

        /** @var SetebanPostRedirecionamento|null $redirect */
        $redirect = SetebanPostRedirecionamento::query()
            ->with('post')
            ->where('slug_antigo', $slug)
            ->first();

        if ($redirect !== null && $redirect->post->isVisivelNoSite($agora)) {
            return ['post' => null, 'redirect_to' => $redirect->post->slug];
        }

        return ['post' => null, 'redirect_to' => null];
    }

    public function capaUrl(): ?string
    {
        if (blank($this->capa_caminho)) {
            return null;
        }

        $caminho = (string) $this->capa_caminho;

        if (str_starts_with($caminho, '/') || str_starts_with($caminho, 'http://') || str_starts_with($caminho, 'https://')) {
            return $caminho;
        }

        return app(SetebanImageService::class)->publicUrl($caminho);
    }

    public function previewUrl(?CarbonInterface $expiresAt = null): string
    {
        return app(SetebanPostPreviewSigner::class)->generateUrl($this, $expiresAt);
    }
}
