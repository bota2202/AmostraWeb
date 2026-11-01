<?php

namespace Tests\Feature;

use App\Http\Controllers\SandboxController;
use App\Models\Log;
use App\Models\Pedido;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Sandbox: o administrador vê o sistema como outro usuário, sem salvar nada.
 */
class SandboxTest extends TestCase
{
    use RefreshDatabase;

    public function test_administrador_ve_o_sistema_com_as_permissoes_do_usuario(): void
    {
        $admin = $this->criarUsuario('admin');
        $vendedor = $this->criarUsuario('representante', permissoes: $this->permissoesVendedor());

        $this->actingAs($admin)->post(route('usuarios.sandbox', $vendedor))->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($vendedor);
        $this->assertSame($admin->id, session(SandboxController::SESSAO));
        $this->assertDatabaseHas('logs', ['acao' => 'sandbox', 'user_id' => $admin->id, 'registro_id' => $vendedor->id]);

        // as permissões são as do vendedor: sem acesso a usuários
        $this->get('/usuarios')->assertForbidden();
        $this->get('/pedidos')->assertOk()->assertSee('Sair do sandbox')->assertSee($vendedor->name);
    }

    public function test_no_sandbox_nada_e_salvo(): void
    {
        $admin = $this->criarUsuario('admin');
        $vendedor = $this->criarUsuario('representante', permissoes: $this->permissoesVendedor());
        $this->actingAs($admin)->post(route('usuarios.sandbox', $vendedor));

        $this->from('/pedidos/create')->post('/pedidos', [
            'cliente_id' => $this->criarCliente()->id,
            'data_emissao' => today()->format('Y-m-d'),
            'amostras' => [['produto_id' => $this->criarProduto()->id, 'quantidade' => 1, 'prazo_avaliacao' => today()->addDays(10)->format('Y-m-d')]],
        ])->assertRedirect('/pedidos/create')->assertSessionHas('error');

        $this->assertSame(0, Pedido::count());
    }

    public function test_sair_do_sandbox_volta_para_o_administrador(): void
    {
        $admin = $this->criarUsuario('admin');
        $gestor = $this->criarUsuario('gestor');
        $this->actingAs($admin)->post(route('usuarios.sandbox', $gestor));

        $this->post(route('sandbox.sair'))->assertRedirect(route('usuarios.index'));

        $this->assertAuthenticatedAs($admin);
        $this->assertNull(session(SandboxController::SESSAO));
        $this->get('/usuarios')->assertOk();
    }

    public function test_sair_do_sistema_dentro_do_sandbox_fica_no_log_como_o_administrador(): void
    {
        $admin = $this->criarUsuario('admin');
        $vendedor = $this->criarUsuario('representante');
        $this->actingAs($admin)->post(route('usuarios.sandbox', $vendedor));

        $this->post(route('logout'))->assertRedirect(route('showLogin'));

        $this->assertGuest();
        $this->assertSame($admin->id, Log::where('acao', 'logout')->value('user_id'));
    }

    public function test_so_administrador_usa_o_sandbox(): void
    {
        $gestor = $this->criarUsuario('gestor', permissoes: ['usuarios' => '*']);
        $vendedor = $this->criarUsuario('representante');

        $this->actingAs($gestor)->post(route('usuarios.sandbox', $vendedor))->assertForbidden();
        $this->assertAuthenticatedAs($gestor);

        // o botão só aparece para administradores
        $this->actingAs($gestor)->get('/usuarios')->assertOk()->assertDontSee(route('usuarios.sandbox', $vendedor));

        $admin = $this->criarUsuario('admin');
        $this->actingAs($admin)->get('/usuarios')->assertSee(route('usuarios.sandbox', $vendedor))->assertDontSee(route('usuarios.sandbox', $admin));
    }
}
