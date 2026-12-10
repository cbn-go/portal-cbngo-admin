<?php

namespace Database\Seeders;

use App\Models\SetebanContato;
use Illuminate\Database\Seeder;

/**
 * Popula de forma idempotente o registro único de `seteban_contato`
 * com os dados atuais do site público do SETEBAN-GO.
 */
class SetebanContatoSeeder extends Seeder
{
    public function run(): void
    {
        if (SetebanContato::query()->where('id', SetebanContato::SINGLETON_ID)->exists()) {
            return;
        }

        SetebanContato::query()->create(SetebanContato::defaultAttributes());
    }
}
