<?php

namespace Tests\Feature\Filament;

use App\Enums\UserRole;
use App\Filament\Resources\SetebanInscricaoResource;
use App\Filament\Resources\SetebanInscricaoResource\Pages\ListSetebanInscricoes;
use App\Filament\Resources\SetebanInscricaoResource\Pages\ViewSetebanInscricao;
use App\Models\SetebanInscricao;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class ViewSetebanInscricaoTest extends TestCase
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

    public function test_super_admin_can_view_record_and_unauthorized_users_receive_forbidden(): void
    {
        $inscricao = SetebanInscricao::factory()->create();

        $this->actingAs($this->superAdmin)
            ->get(SetebanInscricaoResource::getUrl('view', ['record' => $inscricao]))
            ->assertSuccessful();

        $this->actingAs($this->conventionEditor)
            ->get(SetebanInscricaoResource::getUrl('view', ['record' => $inscricao]))
            ->assertForbidden();

        $inactiveAdmin = User::factory()->create([
            'role' => UserRole::SUPER_ADMIN,
            'is_active' => false,
        ]);

        $this->actingAs($inactiveAdmin)
            ->get(SetebanInscricaoResource::getUrl('view', ['record' => $inscricao]))
            ->assertForbidden();
    }

    public function test_view_page_displays_all_sections_fields_and_quick_contact_actions(): void
    {
        $inscricao = SetebanInscricao::factory()->create([
            'nome' => 'Carlos Eduardo Ferreira',
            'email' => 'carlos.ferreira@example.com',
            'whatsapp' => '(62) 98163-1570',
            'whatsapp_digits' => '62981631570',
            'cidade_uf' => 'Anápolis/GO',
            'igreja' => 'Igreja Batista Nacional Central',
            'pastor' => 'Pr. José Almeida',
            'curso' => 'bacharel-livre-em-teologia',
            'modalidade' => 'Semipresencial',
            'unidade' => 'anapolis',
            'observacoes' => "Tenho interesse em aulas noturnas.\nPosso comparecer na sexta-feira.",
            'lgpd_consentimento_em' => Carbon::parse('2026-12-08 14:15:00'),
            'origem' => 'site-seteban',
            'created_at' => Carbon::parse('2026-12-08 14:16:00'),
        ]);

        $this->actingAs($this->superAdmin);

        $expectedWhatsappUrl = $inscricao->whatsappUrl();
        $expectedMailtoUrl = $inscricao->mailtoUrl();

        $this->assertNotNull($expectedWhatsappUrl);
        $this->assertStringStartsWith('https://wa.me/5562981631570?text=', $expectedWhatsappUrl);
        $this->assertNotNull($expectedMailtoUrl);
        $this->assertStringStartsWith('mailto:carlos.ferreira@example.com', $expectedMailtoUrl);

        Livewire::test(ViewSetebanInscricao::class, ['record' => $inscricao->getRouteKey()])
            // 4 seções obrigatórias
            ->assertSee('Candidato')
            ->assertSee('Igreja')
            ->assertSee('Interesse')
            ->assertSee('Registro')
            // Todos os campos
            ->assertSee('Carlos Eduardo Ferreira')
            ->assertSee('carlos.ferreira@example.com')
            ->assertSee('(62) 98163-1570')
            ->assertSee('Anápolis/GO')
            ->assertSee('Igreja Batista Nacional Central')
            ->assertSee('Pr. José Almeida')
            ->assertSee('Bacharel Livre em Teologia')
            ->assertSee('Semipresencial')
            ->assertSee('Extensão Anápolis')
            ->assertSee('Tenho interesse em aulas noturnas.')
            ->assertSee('Posso comparecer na sexta-feira.')
            ->assertSee('08/12/2026 14:16')
            ->assertSee('08/12/2026 14:15')
            ->assertSee('site-seteban')
            // Ações rápidas com nova aba e sem ações de escrita
            ->assertActionExists('openWhatsapp')
            ->assertActionHasUrl('openWhatsapp', $expectedWhatsappUrl)
            ->assertActionShouldOpenUrlInNewTab('openWhatsapp')
            ->assertActionExists('sendEmail')
            ->assertActionHasUrl('sendEmail', $expectedMailtoUrl)
            ->assertActionShouldOpenUrlInNewTab('sendEmail')
            ->assertActionDoesNotExist('edit')
            ->assertActionDoesNotExist('delete');

        // Ação Ver ficha disponível na listagem
        Livewire::test(ListSetebanInscricoes::class)
            ->assertTableActionExists('view');
    }

    public function test_view_page_handles_null_optional_fields_gracefully(): void
    {
        $inscricao = SetebanInscricao::factory()
            ->semCamposOpcionais()
            ->create([
                'nome' => 'Lucas Sem Opcionais',
            ]);

        $this->actingAs($this->superAdmin);

        Livewire::test(ViewSetebanInscricao::class, ['record' => $inscricao->getRouteKey()])
            ->assertSee('Lucas Sem Opcionais')
            ->assertSee('Nenhuma observação informada.');
    }

    public function test_observacoes_never_renders_html_or_script_tags(): void
    {
        $payload = '<script>alert("xss-seteban")</script><img src=x onerror=alert(1)><b>negrito</b>';

        $inscricao = SetebanInscricao::factory()->create([
            'observacoes' => $payload,
        ]);

        $response = $this->actingAs($this->superAdmin)
            ->get(SetebanInscricaoResource::getUrl('view', ['record' => $inscricao]));

        $response->assertSuccessful();
        $response->assertDontSee('<script>alert("xss-seteban")</script>', false);
        $response->assertDontSee('<img src=x onerror=alert(1)>', false);
        $response->assertDontSee('<b>negrito</b>', false);
        $response->assertSee($payload, true);
    }

    public function test_previous_and_next_navigation_respects_order_and_active_list_filters(): void
    {
        $maisAntigaAnapolis = SetebanInscricao::factory()->create([
            'nome' => 'Anápolis Antiga',
            'unidade' => 'anapolis',
            'created_at' => Carbon::parse('2026-12-01 10:00:00'),
        ]);

        $meioSede = SetebanInscricao::factory()->create([
            'nome' => 'Sede Meio',
            'unidade' => 'sede',
            'created_at' => Carbon::parse('2026-12-02 10:00:00'),
        ]);

        $meioAnapolis = SetebanInscricao::factory()->create([
            'nome' => 'Anápolis Meio',
            'unidade' => 'anapolis',
            'created_at' => Carbon::parse('2026-12-03 10:00:00'),
        ]);

        $maisRecenteAnapolis = SetebanInscricao::factory()->create([
            'nome' => 'Anápolis Recente',
            'unidade' => 'anapolis',
            'created_at' => Carbon::parse('2026-12-04 10:00:00'),
        ]);

        $this->actingAs($this->superAdmin);

        // 1. Sem filtro na lista: ordem é maisRecenteAnapolis -> meioAnapolis -> meioSede -> maisAntigaAnapolis
        Livewire::test(ViewSetebanInscricao::class, ['record' => $meioAnapolis->getRouteKey()])
            ->assertActionEnabled('previous')
            ->assertActionHasUrl('previous', SetebanInscricaoResource::getUrl('view', ['record' => $maisRecenteAnapolis]))
            ->assertActionEnabled('next')
            ->assertActionHasUrl('next', SetebanInscricaoResource::getUrl('view', ['record' => $meioSede]));

        // 2. Com filtro de unidade = 'anapolis' aplicado na lista: deve pular $meioSede
        Livewire::test(ListSetebanInscricoes::class)
            ->filterTable('unidade', 'anapolis')
            ->assertCanSeeTableRecords([$maisRecenteAnapolis, $meioAnapolis, $maisAntigaAnapolis], inOrder: true);

        // No meio da lista filtrada: anterior = maisRecenteAnapolis, próxima = maisAntigaAnapolis
        Livewire::test(ViewSetebanInscricao::class, ['record' => $meioAnapolis->getRouteKey()])
            ->assertActionEnabled('previous')
            ->assertActionHasUrl('previous', SetebanInscricaoResource::getUrl('view', ['record' => $maisRecenteAnapolis]))
            ->assertActionEnabled('next')
            ->assertActionHasUrl('next', SetebanInscricaoResource::getUrl('view', ['record' => $maisAntigaAnapolis]));

        // No primeiro item da lista filtrada: anterior desabilitado, próxima = meioAnapolis
        Livewire::test(ViewSetebanInscricao::class, ['record' => $maisRecenteAnapolis->getRouteKey()])
            ->assertActionDisabled('previous')
            ->assertActionEnabled('next')
            ->assertActionHasUrl('next', SetebanInscricaoResource::getUrl('view', ['record' => $meioAnapolis]));

        // No último item da lista filtrada: anterior = meioAnapolis, próxima desabilitado
        Livewire::test(ViewSetebanInscricao::class, ['record' => $maisAntigaAnapolis->getRouteKey()])
            ->assertActionEnabled('previous')
            ->assertActionHasUrl('previous', SetebanInscricaoResource::getUrl('view', ['record' => $meioAnapolis]))
            ->assertActionDisabled('next');
    }
}
