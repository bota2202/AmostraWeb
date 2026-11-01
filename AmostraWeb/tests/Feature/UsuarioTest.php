<?php

namespace Tests\Feature;

use App\Models\Log;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Cadastro de usuários: proteções contra perder o acesso ou o histórico.
 */
class UsuarioTest extends TestCase
{
    use RefreshDatabase;

    private function dados(User $usuario, array $mudancas = []): array
    {
        return [
            'name' => $usuario->name,
            'email' => $usuario->email,
            'cargo' => $usuario->cargo,
            'estabelecimento_id' => $usuario->estabelecimento_id,
            ...$mudancas,
        ];
    }

    public function test_administrador_nao_muda_o_proprio_cargo(): void
    {
        $admin = $this->criarUsuario('admin');

        $this->actingAs($admin)->put(route('usuarios.update', $admin), $this->dados($admin, ['cargo' => 'representante']))
            ->assertSessionHasErrors('cargo');

        $this->assertSame('admin', $admin->fresh()->cargo);
    }

    public function test_gestor_de_estabelecimento_so_muda_de_cargo_depois_de_trocar_o_gestor(): void
    {
        $admin = $this->criarUsuario('admin');
        $estabelecimento = $this->criarEstabelecimento();
        $gestor = $this->criarUsuario('gestor', $estabelecimento);
        $estabelecimento->update(['gestor_id' => $gestor->id]);

        $this->actingAs($admin)->put(route('usuarios.update', $gestor), $this->dados($gestor, ['cargo' => 'representante']))
            ->assertSessionHasErrors('cargo');

        $this->assertSame('gestor', $gestor->fresh()->cargo);
    }

    public function test_usuario_com_acoes_no_log_nao_e_excluido(): void
    {
        $admin = $this->criarUsuario('admin');
        $usuario = $this->criarUsuario('representante');
        Log::registrar($usuario, 'login', modulo: 'autenticacao', userId: $usuario->id);

        $this->actingAs($admin)->delete(route('usuarios.destroy', $usuario))->assertSessionHas('error');
        $this->assertNotNull($usuario->fresh());

        // sem histórico pode ser excluído
        $novo = $this->criarUsuario('representante');
        $this->actingAs($admin)->delete(route('usuarios.destroy', $novo))->assertRedirect(route('usuarios.index'));
        $this->assertNull($novo->fresh());
    }

    public function test_lista_filtra_por_cargo_e_esconde_acoes_sem_permissao(): void
    {
        $gestor = $this->criarUsuario('gestor', permissoes: ['usuarios' => ['visualizar']]);
        $vendedor = $this->criarUsuario('representante', dados: ['name' => 'Vendedor Filtrado']);

        $this->actingAs($gestor)->get(route('usuarios.index', ['cargo' => 'representante']))
            ->assertOk()
            ->assertSee('Vendedor Filtrado')
            ->assertDontSee(route('usuarios.create'))
            ->assertDontSee(route('usuarios.edit', $vendedor));
    }
}
