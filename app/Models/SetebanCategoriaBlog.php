<?php

namespace App\Models;

use App\Models\Concerns\TracksSetebanContent;
use Database\Factories\SetebanCategoriaBlogFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Categoria do Blog do SETEBAN-GO (Avisos, Eventos, Artigos, Formaturas, etc.).
 *
 * @property int $id
 * @property string $nome
 * @property string $slug
 * @property int $ordem
 * @property int|null $updated_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read User|null $updater
 */
class SetebanCategoriaBlog extends Model
{
    /** @use HasFactory<SetebanCategoriaBlogFactory> */
    use HasFactory;

    use TracksSetebanContent;

    protected $table = 'seteban_categorias_blog';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'nome',
        'slug',
        'ordem',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ordem' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $categoria): void {
            if (blank($categoria->slug) && filled($categoria->nome)) {
                $categoria->slug = Str::slug($categoria->nome);
            } else {
                $categoria->slug = Str::slug((string) $categoria->slug);
            }

            if ($categoria->ordem === 0) {
                $maxOrdem = (int) (static::query()->max('ordem') ?? 0);
                $categoria->ordem = $maxOrdem + 1;
            }
        });
    }

    /**
     * @return HasMany<SetebanPost, $this>
     */
    public function posts(): HasMany
    {
        return $this->hasMany(SetebanPost::class, 'categoria_id');
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOrdenadas(Builder $query): Builder
    {
        return $query->orderBy('seteban_categorias_blog.ordem')
            ->orderBy('seteban_categorias_blog.id');
    }
}
