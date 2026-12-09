<?php

namespace App\Models;

use App\Models\Concerns\TracksSetebanContent;
use App\Services\Seteban\SetebanImageService;
use Database\Factories\SetebanMidiaFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Imagem gerenciada no módulo "SETEBAN — Site" (disco dedicado `seteban`).
 *
 * @property int $id
 * @property string|null $titulo
 * @property string $pasta
 * @property string $caminho
 * @property string|null $caminho_original
 * @property string $texto_alternativo
 * @property int $largura
 * @property int $altura
 * @property string $mime_type
 * @property int $tamanho_bytes
 * @property int|null $updated_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read User|null $updater
 */
class SetebanMidia extends Model
{
    /** @use HasFactory<SetebanMidiaFactory> */
    use HasFactory;

    use TracksSetebanContent;

    protected $table = 'seteban_midias';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'titulo',
        'pasta',
        'caminho',
        'caminho_original',
        'texto_alternativo',
        'largura',
        'altura',
        'mime_type',
        'tamanho_bytes',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'largura' => 'integer',
            'altura' => 'integer',
            'tamanho_bytes' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::updated(function (self $midia): void {
            $service = app(SetebanImageService::class);
            $oldCaminho = $midia->getOriginal('caminho');
            $oldOriginal = $midia->getOriginal('caminho_original');

            $toDelete = [];

            if (is_string($oldCaminho) && $oldCaminho !== '' && $oldCaminho !== $midia->caminho) {
                $toDelete[] = $oldCaminho;
            }

            if (is_string($oldOriginal) && $oldOriginal !== '' && $oldOriginal !== $midia->caminho_original) {
                $toDelete[] = $oldOriginal;
            }

            if ($toDelete !== []) {
                $service->disk()->delete(array_values(array_unique($toDelete)));
            }
        });

        static::deleted(function (self $midia): void {
            app(SetebanImageService::class)->deleteFiles($midia->caminho, $midia->caminho_original);
        });
    }

    public function urlPublica(): string
    {
        return app(SetebanImageService::class)->publicUrl($this->caminho);
    }

    /**
     * @return array<string, string>
     */
    public static function pastaOptions(): array
    {
        return [
            'geral' => 'Geral',
            'unidades' => 'Unidades',
            'cursos' => 'Cursos',
            'blog' => 'Blog',
        ];
    }
}
