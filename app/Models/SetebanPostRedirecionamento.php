<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Redirecionamento permanente (301) de slugs antigos de postagens publicadas do Blog do SETEBAN-GO.
 *
 * @property int $id
 * @property int $post_id
 * @property string $slug_antigo
 * @property Carbon $created_at
 * @property-read SetebanPost $post
 */
class SetebanPostRedirecionamento extends Model
{
    protected $table = 'seteban_posts_redirecionamentos';

    public const UPDATED_AT = null;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'post_id',
        'slug_antigo',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'post_id' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<SetebanPost, $this>
     */
    public function post(): BelongsTo
    {
        return $this->belongsTo(SetebanPost::class, 'post_id');
    }
}
