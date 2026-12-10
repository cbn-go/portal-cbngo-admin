<?php

namespace Tests\Feature\Database;

use App\Models\SetebanContato;
use Database\Seeders\SetebanContatoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use LogicException;
use Tests\TestCase;

class SetebanContatoMigrationAndSeederTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION_FILE = 'migrations/2026_12_09_200000_create_seteban_contato_table.php';

    public function test_migration_creates_table_columns_and_rolls_back_cleanly(): void
    {
        $this->assertTrue(Schema::hasTable('seteban_contato'));
        $this->assertTrue(Schema::hasColumns('seteban_contato', [
            'id',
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
            'created_at',
            'updated_at',
        ]));

        $rolledBack = false;

        try {
            $this->runMigrationMethod('down');
            $rolledBack = true;
            $this->assertFalse(Schema::hasTable('seteban_contato'));

            $this->runMigrationMethod('up');
            $rolledBack = false;
            $this->assertTrue(Schema::hasTable('seteban_contato'));
        } finally {
            if ($rolledBack) {
                $this->runMigrationMethod('up');
            }
        }
    }

    public function test_seeder_populates_current_values_is_idempotent_and_enforces_single_record(): void
    {
        $this->seed(SetebanContatoSeeder::class);

        $this->assertDatabaseCount('seteban_contato', 1);

        $contato = SetebanContato::current();
        $this->assertSame(1, $contato->id);
        $this->assertSame('+5562981631570', $contato->whatsapp_e164);
        $this->assertSame('secretaria@setebango.com.br', $contato->email_secretaria);
        $this->assertSame('secretaria@setebango.com.br', $contato->email_inscricoes);
        $this->assertSame('secretaria@setebango.com.br', $contato->email_contato);
        $this->assertSame('Segunda, terça e quinta, 19h–22h', $contato->horario_atendimento);
        $this->assertSame('https://www.instagram.com/seteban_go', $contato->instagram_url);
        $this->assertSame('https://www.facebook.com/setebango', $contato->facebook_url);
        $this->assertNull($contato->youtube_url);
        $this->assertSame('https://setebango.edumax.net.br/adm/', $contato->portal_aluno_url);

        // Idempotência: edição manual não é sobrescrita
        $contato->update(['horario_atendimento' => 'Segunda a quinta, 18h–22h']);
        $this->seed(SetebanContatoSeeder::class);

        $this->assertDatabaseCount('seteban_contato', 1);
        $this->assertSame('Segunda a quinta, 18h–22h', SetebanContato::current()->horario_atendimento);

        // Impede criação de um segundo registro
        $this->expectException(LogicException::class);

        SetebanContato::query()->create(SetebanContato::defaultAttributes());
    }

    private function runMigrationMethod(string $method): void
    {
        $migration = require database_path(self::MIGRATION_FILE);
        $callback = [$migration, $method];
        $this->assertTrue(is_callable($callback), "Método {$method} não encontrado.");
        $callback();
    }
}
