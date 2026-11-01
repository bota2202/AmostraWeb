<?php

namespace Database\Seeders;

use App\Models\Grupo;
use App\Models\Permissao;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Grupos de permissões de exemplo, com membros conforme o cargo.
 * As permissões padrão são criadas pelas migrations (precisam rodar antes).
 * Administradores não precisam de grupo: têm todas as permissões.
 */
class GrupoSeeder extends Seeder
{
    public function run(): void
    {
        $todas = Permissao::all();

        // módulo => ações ('*' = todas as ações do módulo)
        $grupos = [
            'Gestores' => [
                'descricao' => 'Acompanham o estabelecimento, decidem solicitações de prazo e consultam clientes e produtos.',
                'cargo' => 'gestor',
                'permissoes' => [
                    'pedidos' => '*',
                    'amostras' => '*',
                    'solicitacoes_prazo' => '*',
                    // cadastros só para consulta; estabelecimentos e administração ficam com o administrador
                    'clientes' => ['visualizar'],
                    'produtos' => ['visualizar'],
                ],
            ],
            'Vendedores' => [
                'descricao' => 'Cadastram pedidos e amostras, registram o retorno do cliente, pedem prazo e consultam clientes e produtos.',
                'cargo' => 'representante',
                'permissoes' => [
                    'pedidos' => '*',
                    'amostras' => ['visualizar', 'criar', 'editar', 'cancelar'],
                    'solicitacoes_prazo' => ['visualizar', 'criar', 'excluir'],
                    // cadastros só para consulta
                    'clientes' => ['visualizar'],
                    'produtos' => ['visualizar'],
                ],
            ],
        ];

        foreach ($grupos as $nome => $dados) {
            $grupo = Grupo::create(['nome' => $nome, 'descricao' => $dados['descricao']]);

            $ids = $todas->filter(function (Permissao $p) use ($dados) {
                $acoes = $dados['permissoes'][$p->modulo] ?? [];
                return $acoes === '*' || in_array($p->acao, $acoes, true);
            })->pluck('id');

            $grupo->permissoes()->sync($ids);
            $grupo->users()->sync(User::where('cargo', $dados['cargo'])->pluck('id'));
        }
    }
}
