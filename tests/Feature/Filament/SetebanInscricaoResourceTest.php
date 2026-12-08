<?php

namespace Tests\Feature\Filament;

use App\Enums\UserRole;
use App\Filament\Resources\SetebanInscricaoResource;
use App\Filament\Resources\SetebanInscricaoResource\Pages\ListSetebanInscricoes;
use App\Models\SetebanInscricao;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class SetebanInscricaoResourceTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    private User $conventionEditor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = User::factory()->create([
            'role' => UserRole::SUPER_ADMIN,
            'is_active' => true,
        ]);

        $this->conventionEditor = User::factory()->create([
            'role' => UserRole::CONVENTION_EDITOR,
            'is_active' => true,
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_super_admin_can_access_list_and_other_roles_are_forbidden(): void
    {
        $this->actingAs($this->superAdmin)
            ->get('/admin/seteban/inscricoes')
            ->assertSuccessful()
            ->assertSee('Inscrições SETEBAN');

        $this->actingAs($this->conventionEditor)
            ->get('/admin/seteban/inscricoes')
            ->assertForbidden();

        $inactiveAdmin = User::factory()->create([
            'role' => UserRole::SUPER_ADMIN,
            'is_active' => false,
        ]);

        $this->actingAs($inactiveAdmin)
            ->get('/admin/seteban/inscricoes')
            ->assertForbidden();
    }

    public function test_resource_is_strictly_read_only_in_v1(): void
    {
        $inscricao = SetebanInscricao::factory()->create();

        $this->actingAs($this->superAdmin);

        $this->assertFalse(SetebanInscricaoResource::canCreate());
        $this->assertFalse(SetebanInscricaoResource::canEdit($inscricao));
        $this->assertFalse(SetebanInscricaoResource::canDelete($inscricao));
        $this->assertFalse(SetebanInscricaoResource::canDeleteAny());
        $this->assertArrayNotHasKey('create', SetebanInscricaoResource::getPages());
        $this->assertArrayNotHasKey('edit', SetebanInscricaoResource::getPages());

        Livewire::test(ListSetebanInscricoes::class)
            ->assertActionDoesNotExist('create')
            ->assertTableActionDoesNotExist('edit')
            ->assertTableActionDoesNotExist('delete')
            ->assertTableBulkActionDoesNotExist('delete');
    }

    public function test_list_displays_columns_readable_labels_and_orders_newest_first(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-08 15:00:00'));

        $antiga = SetebanInscricao::factory()->create([
            'nome' => 'Ana Antiga',
            'email' => 'ana.antiga@example.com',
            'whatsapp' => '(62) 98111-2222',
            'whatsapp_digits' => '62981112222',
            'unidade' => 'anapolis',
            'curso' => 'bacharel-livre-em-teologia',
            'cidade_uf' => 'Anápolis/GO',
            'created_at' => now()->subDays(5),
        ]);

        $recente = SetebanInscricao::factory()->create([
            'nome' => 'Bruno Recente',
            'email' => 'bruno.recente@example.com',
            'whatsapp' => '(62) 98163-1570',
            'whatsapp_digits' => '62981631570',
            'unidade' => 'sede',
            'curso' => 'bacharel-livre-em-teologia',
            'cidade_uf' => 'Goiânia/GO',
            'created_at' => now()->subHour(),
        ]);

        $this->actingAs($this->superAdmin);

        Livewire::test(ListSetebanInscricoes::class)
            ->assertCanSeeTableRecords([$recente, $antiga], inOrder: true)
            ->assertSee('Sede — Goiânia')
            ->assertSee('Extensão Anápolis')
            ->assertSee('Bacharel Livre em Teologia')
            ->assertSee('Goiânia/GO')
            ->assertSee('(62) 98163-1570');
    }

    public function test_search_matches_name_email_and_whatsapp_with_or_without_mask(): void
    {
        $maria = SetebanInscricao::factory()->create([
            'nome' => 'Maria Clara Santos',
            'email' => 'maria.clara@example.com',
            'whatsapp' => '(62) 98163-1570',
            'whatsapp_digits' => '62981631570',
        ]);

        $joao = SetebanInscricao::factory()->create([
            'nome' => 'João Pedro Almeida',
            'email' => 'joao.pedro@example.com',
            'whatsapp' => '(64) 99222-3344',
            'whatsapp_digits' => '64992223344',
        ]);

        $this->actingAs($this->superAdmin);

        // Por nome (sem dígitos não deve casar João via whatsapp)
        Livewire::test(ListSetebanInscricoes::class)
            ->searchTable('Maria Clara')
            ->assertCanSeeTableRecords([$maria])
            ->assertCanNotSeeTableRecords([$joao]);

        // Por e-mail
        Livewire::test(ListSetebanInscricoes::class)
            ->searchTable('joao.pedro@example.com')
            ->assertCanSeeTableRecords([$joao])
            ->assertCanNotSeeTableRecords([$maria]);

        // Por WhatsApp com máscara
        Livewire::test(ListSetebanInscricoes::class)
            ->searchTable('(62) 98163-1570')
            ->assertCanSeeTableRecords([$maria])
            ->assertCanNotSeeTableRecords([$joao]);

        // Por WhatsApp sem máscara
        Livewire::test(ListSetebanInscricoes::class)
            ->searchTable('62981631570')
            ->assertCanSeeTableRecords([$maria])
            ->assertCanNotSeeTableRecords([$joao]);

        // Por WhatsApp com DDI +55
        Livewire::test(ListSetebanInscricoes::class)
            ->searchTable('+55 (62) 98163-1570')
            ->assertCanSeeTableRecords([$maria])
            ->assertCanNotSeeTableRecords([$joao]);

        // Por trecho do WhatsApp (sem DDD)
        Livewire::test(ListSetebanInscricoes::class)
            ->searchTable('99222-3344')
            ->assertCanSeeTableRecords([$joao])
            ->assertCanNotSeeTableRecords([$maria]);
    }

    public function test_filters_by_all_five_units_and_course(): void
    {
        $unidades = ['sede', 'renovo', 'filadelfia', 'anapolis', 'rio-verde'];
        $porUnidade = [];

        foreach ($unidades as $slug) {
            $porUnidade[$slug] = SetebanInscricao::factory()->create([
                'unidade' => $slug,
                'curso' => 'bacharel-livre-em-teologia',
            ]);
        }

        $outroCurso = SetebanInscricao::factory()->create([
            'unidade' => 'sede',
            'curso' => 'curso-especial-teste',
        ]);

        $this->actingAs($this->superAdmin);

        foreach ($unidades as $slug) {
            $esperado = $slug === 'sede'
                ? [$porUnidade['sede'], $outroCurso]
                : [$porUnidade[$slug]];

            $naoEsperado = collect($porUnidade)
                ->except($slug)
                ->values()
                ->all();

            Livewire::test(ListSetebanInscricoes::class)
                ->filterTable('unidade', $slug)
                ->assertCanSeeTableRecords($esperado)
                ->assertCanNotSeeTableRecords($naoEsperado);
        }

        Livewire::test(ListSetebanInscricoes::class)
            ->filterTable('curso', 'bacharel-livre-em-teologia')
            ->assertCanSeeTableRecords(array_values($porUnidade))
            ->assertCanNotSeeTableRecords([$outroCurso]);
    }

    public function test_period_filter_supports_custom_range_and_shortcuts(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-15 12:00:00'));

        $hoje = SetebanInscricao::factory()->create([
            'nome' => 'Inscrição Hoje',
            'created_at' => Carbon::parse('2026-12-15 10:00:00'),
        ]);

        $haCincoDias = SetebanInscricao::factory()->create([
            'nome' => 'Inscrição 5 dias',
            'created_at' => Carbon::parse('2026-12-10 09:00:00'),
        ]);

        $inicioDoMes = SetebanInscricao::factory()->create([
            'nome' => 'Inscrição início mês',
            'created_at' => Carbon::parse('2026-12-02 08:00:00'),
        ]);

        $mesPassado = SetebanInscricao::factory()->create([
            'nome' => 'Inscrição mês passado',
            'created_at' => Carbon::parse('2026-11-20 14:00:00'),
        ]);

        $this->actingAs($this->superAdmin);

        // Atalho: Últimos 7 dias
        Livewire::test(ListSetebanInscricoes::class)
            ->filterTable('periodo', ['atalho' => 'ultimos_7_dias'])
            ->assertCanSeeTableRecords([$hoje, $haCincoDias])
            ->assertCanNotSeeTableRecords([$inicioDoMes, $mesPassado]);

        // Atalho: Este mês
        Livewire::test(ListSetebanInscricoes::class)
            ->filterTable('periodo', ['atalho' => 'este_mes'])
            ->assertCanSeeTableRecords([$hoje, $haCincoDias, $inicioDoMes])
            ->assertCanNotSeeTableRecords([$mesPassado]);

        // Intervalo customizado De / Até
        Livewire::test(ListSetebanInscricoes::class)
            ->filterTable('periodo', [
                'from' => '2026-12-01',
                'until' => '2026-12-11',
            ])
            ->assertCanSeeTableRecords([$haCincoDias, $inicioDoMes])
            ->assertCanNotSeeTableRecords([$hoje, $mesPassado]);
    }

    public function test_navigation_badge_counts_last_seven_days_and_hides_when_zero(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-15 12:00:00'));

        $this->assertSame('SETEBAN-GO', SetebanInscricaoResource::getNavigationGroup());
        $this->assertNull(SetebanInscricaoResource::getNavigationBadge());

        SetebanInscricao::factory()->create(['created_at' => now()->subDays(10)]);
        $this->assertNull(SetebanInscricaoResource::getNavigationBadge());

        SetebanInscricao::factory()->count(2)->create(['created_at' => now()->subDays(3)]);
        SetebanInscricao::factory()->create(['created_at' => now()->subHours(2)]);

        $this->assertSame('3', SetebanInscricaoResource::getNavigationBadge());
    }

    public function test_list_loads_quickly_and_filters_accurately_with_5000_records(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-15 12:00:00'));

        $unidades = ['sede', 'renovo', 'filadelfia', 'anapolis', 'rio-verde'];
        $baseTime = Carbon::parse('2026-11-01 08:00:00');
        $rows = [];

        for ($i = 1; $i <= 4999; $i++) {
            $digits = sprintf('629%08d', $i);
            $rows[] = [
                'nome' => "Candidato Lote {$i}",
                'email' => "candidato{$i}@example.com",
                'whatsapp' => sprintf('(62) 9%04d-%04d', intdiv($i, 10000), $i % 10000),
                'whatsapp_digits' => $digits,
                'cidade_uf' => 'Goiânia/GO',
                'igreja' => 'CBN Teste',
                'pastor' => null,
                'curso' => 'bacharel-livre-em-teologia',
                'modalidade' => 'Presencial',
                'unidade' => $unidades[$i % 5],
                'observacoes' => null,
                'lgpd_consentimento_em' => $baseTime->copy()->addMinutes($i * 10)->toDateTimeString(),
                'origem' => 'site-seteban',
                'created_at' => $baseTime->copy()->addMinutes($i * 10)->toDateTimeString(),
            ];

            if (count($rows) === 500) {
                DB::table('seteban_inscricoes')->insert($rows);
                $rows = [];
            }
        }

        if ($rows !== []) {
            DB::table('seteban_inscricoes')->insert($rows);
        }

        $alvo = SetebanInscricao::factory()->create([
            'nome' => 'Alvo Performance Rio Verde',
            'email' => 'alvo.perf@example.com',
            'whatsapp' => '(64) 99988-7766',
            'whatsapp_digits' => '64999887766',
            'unidade' => 'rio-verde',
            'created_at' => Carbon::parse('2026-12-15 11:59:00'),
        ]);

        $this->assertSame(5000, SetebanInscricao::query()->count());

        $this->actingAs($this->superAdmin);

        $startedAt = microtime(true);

        Livewire::test(ListSetebanInscricoes::class)
            ->assertCountTableRecords(5000)
            ->filterTable('unidade', 'rio-verde')
            ->filterTable('periodo', ['atalho' => 'ultimos_7_dias'])
            ->searchTable('(64) 99988-7766')
            ->assertCanSeeTableRecords([$alvo])
            ->assertCountTableRecords(1);

        $elapsedSeconds = microtime(true) - $startedAt;

        $this->assertLessThan(
            10.0,
            $elapsedSeconds,
            sprintf('A listagem/filtragem com 5.000 registros levou %.2fs (acima do esperado).', $elapsedSeconds)
        );
    }
}
