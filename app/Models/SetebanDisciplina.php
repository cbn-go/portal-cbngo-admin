<?php

namespace App\Models;

use App\Enums\SetebanDisciplinaTipo;
use App\Models\Concerns\TracksSetebanContent;
use Database\Factories\SetebanDisciplinaFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Disciplina (ou Projeto Final) da grade curricular de um curso do SETEBAN-GO.
 *
 * @property int $id
 * @property int $curso_id
 * @property int|null $semestre
 * @property int $ordem
 * @property string $nome
 * @property SetebanDisciplinaTipo $tipo
 * @property int|null $carga_horaria
 * @property string|null $ementa
 * @property int|null $updated_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read SetebanCurso $curso
 * @property-read User|null $updater
 */
class SetebanDisciplina extends Model
{
    /** @use HasFactory<SetebanDisciplinaFactory> */
    use HasFactory;

    use TracksSetebanContent;

    protected $table = 'seteban_disciplinas';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'curso_id',
        'semestre',
        'ordem',
        'nome',
        'tipo',
        'carga_horaria',
        'ementa',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'curso_id' => 'integer',
            'semestre' => 'integer',
            'ordem' => 'integer',
            'tipo' => SetebanDisciplinaTipo::class,
            'carga_horaria' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $disciplina): void {
            if ($disciplina->ordem === 0) {
                $maxOrdem = (int) (static::query()
                    ->where('curso_id', $disciplina->curso_id)
                    ->max('ordem') ?? 0);

                $disciplina->ordem = $maxOrdem + 1;
            }
        });
    }

    /**
     * @return BelongsTo<SetebanCurso, $this>
     */
    public function curso(): BelongsTo
    {
        return $this->belongsTo(SetebanCurso::class, 'curso_id');
    }
}
