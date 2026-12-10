<?php

namespace Database\Seeders;

use App\Models\SetebanCategoriaBlog;
use Illuminate\Database\Seeder;

/**
 * Popula as categorias iniciais do Blog do SETEBAN-GO de forma idempotente,
 * sem sobrescrever edições manuais feitas posteriormente no painel.
 */
class SetebanCategoriaBlogSeeder extends Seeder
{
    public function run(): void
    {
        $categorias = [
            ['slug' => 'avisos', 'nome' => 'Avisos', 'ordem' => 1],
            ['slug' => 'eventos', 'nome' => 'Eventos', 'ordem' => 2],
            ['slug' => 'artigos', 'nome' => 'Artigos', 'ordem' => 3],
            ['slug' => 'formaturas', 'nome' => 'Formaturas', 'ordem' => 4],
        ];

        foreach ($categorias as $categoria) {
            SetebanCategoriaBlog::query()->firstOrCreate(
                ['slug' => $categoria['slug']],
                [
                    'nome' => $categoria['nome'],
                    'ordem' => $categoria['ordem'],
                ],
            );
        }
    }
}
