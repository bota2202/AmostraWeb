<?php

namespace Tests\Feature;

use App\Models\Amostra;
use App\Models\Log;
use App\Models\Pedido;
use App\Models\Solicitacao_Prazo;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Dados e modo de demonstração (usados na apresentação do sistema).
 */
class DemonstracaoTest extends TestCase
{
    use RefreshDatabase;

    public function test_dados_de_demonstracao_sao_coerentes(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertGreaterThan(30, Pedido::count());
        $this->assertGreaterThan(0, Amostra::where('status', 'aprovada')->count());
        $this->assertGreaterThan(0, Amostra::where('status', 'reprovada')->count());

        // o status do pedido acompanha as amostras
        Pedido::with('amostras')->get()->each(function (Pedido $pedido) {
            $emAberto = $pedido->amostras->contains(fn (Amostra $a) => $a->emAberto());
            $this->assertSame($emAberto ? 'aberto' : 'fechado', $pedido->status, 'Pedido '.$pedido->codigo);
        });

        // nenhuma amostra em análise com o prazo vencido (o sistema já marcou como atrasada)
        $this->assertSame(0, Amostra::where('status', 'em_analise')->whereDate('prazo_avaliacao', '<', today())->count());

        // cada gestor tem solicitações para decidir
        foreach (['carla.mendes', 'rafael.souza'] as $codigo) {
            $gestor = User::where('codigo_usuario', $codigo)->first();
            $this->assertGreaterThan(0, Solicitacao_Prazo::query()->aguardandoDecisaoDe($gestor)->count(), $codigo);
        }

        // o histórico ficou no log, com quem fez cada ação
        $this->assertTrue(Log::where('acao', 'criar')->where('tipo_registro', 'Pedido')->whereNotNull('user_id')->exists());
        $this->assertTrue(Log::whereNull('user_id')->where('valor_novo', 'atrasada')->exists());
        $this->assertFalse(User::where('codigo_usuario', 'patricia.rocha')->value('status'));

        // gestor: só a operação; cadastros só para consulta; sem estabelecimentos e administração
        $carla = User::where('codigo_usuario', 'carla.mendes')->first();
        foreach (['/pedidos', '/amostras', '/solicitacoes-prazo', '/clientes', '/produtos'] as $url) {
            $this->actingAs($carla)->get($url)->assertOk();
        }
        foreach (['/clientes/create', '/produtos/create', '/clientes/importar', '/estabelecimentos', '/usuarios', '/grupos', '/logs'] as $url) {
            $this->actingAs($carla)->get($url)->assertForbidden();
        }
        $this->actingAs($carla)->get('/dashboard')->assertDontSee('Administração')->assertDontSee(route('estabelecimentos.index'));

        // vendedor: clientes e produtos só para consulta
        $bruno = User::where('codigo_usuario', 'bruno.lima')->first();
        $this->actingAs($bruno)->get('/clientes')->assertOk()->assertDontSee(route('clientes.create'));
        $this->actingAs($bruno)->get('/clientes/create')->assertForbidden();
        $this->actingAs($bruno)->get('/clientes/1/edit')->assertForbidden();

        // e as telas abrem com esses dados
        $admin = User::where('codigo_usuario', 'ana.ribeiro')->first();
        $this->actingAs($admin)->get('/dashboard')->assertOk()->assertSee('Desempenho dos vendedores')->assertSee('Atividade recente');
        $this->actingAs($admin)->get('/logs')->assertOk()->assertSee('cadastrou o pedido');
    }


    public function test_codigo_de_senha_aparece_na_tela_so_na_demonstracao_sem_email(): void
    {
        Mail::fake();
        $usuario = $this->criarUsuario();

        config(['amostraweb.demonstracao' => true, 'mail.default' => 'log']);
        $this->post(route('senha.enviar'), ['email' => $usuario->email])->assertSessionHas('codigo_demonstracao');

        config(['amostraweb.demonstracao' => true, 'mail.default' => 'smtp']);
        $this->post(route('senha.enviar'), ['email' => $usuario->email])->assertSessionMissing('codigo_demonstracao');

        config(['amostraweb.demonstracao' => false, 'mail.default' => 'log']);
        $this->post(route('senha.enviar'), ['email' => $usuario->email])->assertSessionMissing('codigo_demonstracao');
    }

    public function test_dashboard_do_vendedor_mostra_so_os_dados_dele(): void
    {
        $vendedor = $this->criarUsuario('representante', permissoes: $this->permissoesVendedor());
        $outro = $this->criarUsuario('representante');
        $this->criarPedido($vendedor, ['+3 days']);
        $this->criarPedido($outro, ['+3 days', '+4 days']);

        $this->actingAs($vendedor)->get('/dashboard')
            ->assertOk()
            ->assertSee('os seus pedidos')
            ->assertDontSee('Desempenho dos vendedores')
            ->assertSeeInOrder(['1', 'vencem em até']);
    }
}
