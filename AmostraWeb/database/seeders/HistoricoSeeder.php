<?php

namespace Database\Seeders;

use App\Models\Amostra;
use App\Models\Cliente;
use App\Models\Grupo;
use App\Models\Log;
use App\Models\Pedido;
use App\Models\Produto;
use App\Models\Solicitacao_Prazo;
use App\Models\User;
use Closure;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use SplPriorityQueue;

/**
 * Seis meses de uso do sistema, para a demonstração.
 *
 * As ações acontecem em ordem, cada uma na sua data e feita pelo usuário certo:
 * vendedores cadastram pedidos e registram o retorno dos clientes, pedem prazo,
 * gestores decidem, o sistema marca as amostras atrasadas. Tudo passa pelas
 * regras do sistema, então os status, o dashboard e os logs ficam coerentes.
 */
class HistoricoSeeder extends Seeder
{
    private const DIAS = 180;

    private SplPriorityQueue $agenda;

    private int $ordem = 0;

    private Carbon $agora;

    /** @var array<string, bool> usuário|dia que já "entrou" no sistema */
    private array $entradas = [];

    private const OBSERVACOES_PEDIDO = [
        'Cliente pediu entrega no período da manhã.',
        'Amostras para avaliação da equipe de segurança do trabalho.',
        'Retornar contato depois da avaliação.',
        'Cliente está trocando de fornecedor.',
        null, null, null,
    ];

    private const APROVACOES = [
        'Cliente aprovou e vai fazer o pedido de compra.',
        'Aprovada. Cliente pediu orçamento para 200 unidades.',
        'Produto atendeu à norma exigida pelo cliente.',
        'Aprovada pela equipe de segurança do cliente.',
        null,
    ];

    private const REPROVACOES = [
        'Cliente achou o preço acima do orçamento.',
        'Material não atendeu à espessura pedida.',
        'Cliente preferiu manter o fornecedor atual.',
        'Cor diferente do padrão da empresa.',
    ];

    private const CANCELAMENTOS = [
        'Cliente desistiu da compra.',
        'Produto enviado errado; outra amostra será cadastrada.',
        'Obra do cliente foi cancelada.',
    ];

    private const JUSTIFICATIVAS = [
        'Cliente ainda não conseguiu testar o produto em campo.',
        'Responsável pela avaliação está de férias até a próxima semana.',
        'A obra atrasou e o produto só será instalado no fim do mês.',
        'Cliente pediu mais tempo para comparar com o fornecedor atual.',
    ];

    // de onde cada usuário costuma acessar (aparece nos detalhes do log)
    private const ACESSOS = [
        'ana.ribeiro' => ['192.168.10.11', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36'],
        'carla.mendes' => ['192.168.10.24', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36 Edg/141.0.0.0'],
        'rafael.souza' => ['192.168.20.15', 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_6) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Safari/605.1.15'],
        'bruno.lima' => ['177.92.41.130', 'Mozilla/5.0 (Linux; Android 14; SM-A546E) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Mobile Safari/537.36'],
        'juliana.costa' => ['192.168.10.37', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:132.0) Gecko/20100101 Firefox/132.0'],
        'marcos.oliveira' => ['192.168.20.42', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36'],
        'fernanda.alves' => ['189.40.88.17', 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1'],
        'lucas.pereira' => ['192.168.30.12', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36'],
        'patricia.rocha' => ['192.168.30.19', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36'],
    ];

    public function run(): void
    {
        mt_srand(360); // mesma história a cada execução (só as datas acompanham o dia de hoje)

        $this->agora = now();
        $this->agenda = new SplPriorityQueue();
        $this->agenda->setExtractFlags(SplPriorityQueue::EXTR_DATA);

        $inicio = today()->subDays(self::DIAS);
        $usuario = fn (string $codigo) => User::where('codigo_usuario', $codigo)->firstOrFail();
        $ana = $usuario('ana.ribeiro');
        $patricia = $usuario('patricia.rocha');
        $todosVendedores = User::where('cargo', 'representante')->where('status', true)->with('estabelecimento.gestor')->get();

        for ($dia = 0; $dia <= self::DIAS; $dia++) {
            $data = $inicio->copy()->addDays($dia);

            // o sistema marca as amostras atrasadas todo dia de manhã
            $this->agendar($data->copy()->setTime(6, 0), null, fn () => Amostra::marcarAtrasadas());

            if ($data->isWeekend()) {
                continue;
            }

            // em média, um pedido novo a cada dois dias úteis
            if (mt_rand(1, 100) <= 50) {
                // a Patrícia sai da empresa no dia 72
                $vendedores = $todosVendedores->reject(fn (User $u) => $dia >= 70 && $u->is($patricia))->values();
                $vendedor = $vendedores[mt_rand(0, $vendedores->count() - 1)];

                // às vezes o gestor cadastra em nome do vendedor
                $quem = mt_rand(1, 100) <= 15 ? ($this->gestorDe($vendedor) ?? $vendedor) : $vendedor;
                $this->agendar($this->horario($data), $quem, fn () => $this->cadastrarPedido($vendedor));
            }
        }

        $this->agendarCadastros($inicio, $ana, $patricia);
        $this->executar();
        $this->garantirSolicitacoesPendentes();

        Carbon::setTestNow();
        auth()->forgetGuards();
    }

    /* ------------------------------------------------------------------
     | Agenda
     * ------------------------------------------------------------------ */

    private function agendar(Carbon $quando, ?User $quem, Closure $acao): void
    {
        // a mais antiga sai primeiro; empate: a que foi agendada antes
        $this->agenda->insert(compact('quando', 'quem', 'acao'), [-$quando->getTimestamp(), -(++$this->ordem)]);
    }

    private function executar(): void
    {
        while (! $this->agenda->isEmpty()) {
            ['quando' => $quando, 'quem' => $quem, 'acao' => $acao] = $this->agenda->extract();

            // o que ficaria para depois de hoje ainda não aconteceu
            if ($quando->gt($this->agora)) {
                continue;
            }

            $this->entrar($quem, $quando);
            Carbon::setTestNow($quando);
            $acao();
        }
    }

    /**
     * Age como o usuário (o log registra quem fez, o IP e o navegador).
     * Nos últimos dias, registra também a entrada no sistema.
     */
    private function entrar(?User $quem, Carbon $quando): void
    {
        auth()->forgetGuards();
        if (! $quem) {
            return;
        }

        [$ip, $navegador] = self::ACESSOS[$quem->codigo_usuario] ?? ['192.168.10.50', self::ACESSOS['ana.ribeiro'][1]];
        request()->server->set('REMOTE_ADDR', $ip);
        request()->headers->set('User-Agent', $navegador);
        auth()->setUser($quem);

        $chave = $quem->id.'|'.$quando->toDateString();
        if ($quando->gte($this->agora->copy()->startOfDay()->subDays(3)) && ! isset($this->entradas[$chave])) {
            $this->entradas[$chave] = true;
            Carbon::setTestNow($quando->copy()->subMinutes(mt_rand(2, 20)));
            Log::registrar($quem, 'login', observacao: 'IP '.$ip, modulo: 'autenticacao');
        }
    }

    private function horario(Carbon $dia): Carbon
    {
        return $dia->copy()->setTime(mt_rand(8, 17), mt_rand(0, 59), mt_rand(0, 59));
    }

    /**
     * Horário comercial no último dia útil antes de agora.
     */
    private function horarioRecente(): Carbon
    {
        $dia = $this->agora->copy()->subDay();
        while ($dia->isWeekend()) {
            $dia->subDay();
        }

        return $this->horario($dia);
    }

    /**
     * Próximo dia útil (as pessoas não trabalham no fim de semana).
     */
    private function diaUtil(Carbon $data): Carbon
    {
        $data = $data->copy();
        while ($data->isWeekend()) {
            $data->addDay();
        }

        return $this->horario($data);
    }

    private function gestorDe(User $vendedor): ?User
    {
        return $vendedor->estabelecimento?->gestor;
    }

    /* ------------------------------------------------------------------
     | Pedidos e amostras
     * ------------------------------------------------------------------ */

    private function cadastrarPedido(User $vendedor): void
    {
        $clientes = Cliente::where('status', true)->pluck('id');
        $produtos = Produto::where('status', true)->pluck('id')->shuffle(mt_rand())->values();
        $prazoDias = [15, 20, 30][mt_rand(0, 2)];

        $pedido = Log::emLote(fn () => DB::transaction(function () use ($vendedor, $clientes, $produtos, $prazoDias) {
            $pedido = Pedido::create([
                'cliente_id' => $clientes[mt_rand(0, $clientes->count() - 1)],
                'user_id' => $vendedor->id,
                'estabelecimento_id' => $vendedor->estabelecimento_id,
                'observacao' => self::OBSERVACOES_PEDIDO[mt_rand(0, count(self::OBSERVACOES_PEDIDO) - 1)],
                'data_emissao' => today(),
                'status' => 'aberto',
            ]);

            for ($i = 0, $total = mt_rand(1, 4); $i < $total; $i++) {
                $pedido->amostras()->create([
                    'produto_id' => $produtos[$i],
                    'quantidade' => [1, 2, 5, 10][mt_rand(0, 3)],
                    'prazo_avaliacao' => today()->addDays($prazoDias),
                    'status' => 'em_analise',
                ]);
            }

            return $pedido;
        }));

        foreach ($pedido->amostras as $amostra) {
            $this->planejarDesfecho($amostra, $vendedor);
        }
    }

    /**
     * O que vai acontecer com a amostra: cancelamento, pedido de prazo ou o retorno do cliente.
     */
    private function planejarDesfecho(Amostra $amostra, User $vendedor): void
    {
        $sorteio = mt_rand(1, 100);
        $prazo = $amostra->prazo_avaliacao;

        if ($sorteio <= 7) {
            $this->agendar($this->diaUtil(today()->addDays(mt_rand(2, 8))), $vendedor, fn () => $amostra->fresh()->alterarStatus(
                'cancelada', 'Cancelamento: '.self::CANCELAMENTOS[mt_rand(0, count(self::CANCELAMENTOS) - 1)]));

            return;
        }

        if ($sorteio <= 25) {
            $this->agendar($this->diaUtil($prazo->copy()->subDays(mt_rand(1, 4))), $vendedor, fn () => $this->pedirPrazo($amostra, $vendedor));

            return;
        }

        // retorno do cliente: em geral dentro do prazo; às vezes bem depois (a amostra fica atrasada antes)
        $dias = (int) today()->diffInDays($prazo);
        $limite = mt_rand(1, 100) <= 30 ? $dias + 25 : $dias;
        $this->agendarRetorno($amostra, $vendedor, today()->addDays(mt_rand(5, max(6, $limite))));
    }

    private function agendarRetorno(Amostra $amostra, User $vendedor, Carbon $quando): void
    {
        // o gestor também registra retornos de vez em quando
        $quem = mt_rand(1, 100) <= 20 ? ($this->gestorDe($vendedor) ?? $vendedor) : $vendedor;

        $this->agendar($this->diaUtil($quando), $quem, function () use ($amostra) {
            $amostra = $amostra->fresh();
            if (! $amostra->emAberto()) {
                return;
            }

            mt_rand(1, 100) <= 72
                ? $amostra->alterarStatus('aprovada', self::APROVACOES[mt_rand(0, count(self::APROVACOES) - 1)] ?? 'Amostra aprovada pelo cliente.')
                : $amostra->alterarStatus('reprovada', self::REPROVACOES[mt_rand(0, count(self::REPROVACOES) - 1)]);
        });
    }

    private function pedirPrazo(Amostra $amostra, User $vendedor): void
    {
        $amostra = $amostra->fresh();
        if (! $amostra->emAberto()) {
            return;
        }

        $solicitacao = $this->criarSolicitacao($amostra, $vendedor);

        // o gestor (ou a administradora) responde em alguns dias
        $gestor = $this->gestorDe($vendedor) ?? User::where('cargo', 'admin')->first();
        $this->agendar($this->diaUtil(today()->addDays(mt_rand(1, 3))), $gestor, function () use ($solicitacao, $gestor, $amostra, $vendedor) {
            $solicitacao = $solicitacao->fresh();
            if (! $solicitacao->pendente()) {
                return;
            }

            $aprovada = mt_rand(1, 100) <= 80;
            $solicitacao->decidir($gestor, $aprovada ? 'aprovada' : 'reprovada', $aprovada
                ? 'Ok, prazo liberado.'
                : 'O prazo já é suficiente; precisamos da resposta do cliente.');

            $prazo = $amostra->fresh()->prazo_avaliacao;
            $this->agendarRetorno($amostra, $vendedor, $prazo->copy()->subDays(mt_rand(0, 6))->max(today()->addDay()));
        });
    }

    private function criarSolicitacao(Amostra $amostra, User $vendedor): Solicitacao_Prazo
    {
        return $amostra->solicitacoesPrazo()->create([
            'solicitante_id' => $vendedor->id,
            'justificativa' => self::JUSTIFICATIVAS[mt_rand(0, count(self::JUSTIFICATIVAS) - 1)],
            'prazo_atual' => $amostra->prazo_avaliacao,
            'novo_prazo' => $amostra->prazo_avaliacao->copy()->addDays([7, 10, 15][mt_rand(0, 2)])->max(today()->addDays(5)),
            'situacao' => 'pendente',
            'data_solicitacao' => now(),
        ]);
    }

    /**
     * Deixa algumas solicitações esperando a decisão do gestor (aparecem no dashboard e no menu).
     */
    private function garantirSolicitacoesPendentes(): void
    {
        $pendentes = Solicitacao_Prazo::where('situacao', 'pendente')->with('amostra.pedido')->get()
            ->countBy(fn (Solicitacao_Prazo $s) => $s->amostra->pedido->estabelecimento_id);

        Amostra::query()->emAberto()
            ->whereDoesntHave('solicitacoesPrazo', fn ($q) => $q->where('situacao', 'pendente'))
            ->with('pedido.user')
            ->orderBy('prazo_avaliacao')
            ->get()
            // pelo menos duas por estabelecimento, para cada gestor ter o que decidir
            ->groupBy(fn (Amostra $a) => $a->pedido->estabelecimento_id)
            ->flatMap(fn ($doEstabelecimento, $estabelecimento) => $doEstabelecimento->unique('pedido_id')
                ->take(max(0, 2 - ($pendentes[$estabelecimento] ?? 0))))
            ->each(function (Amostra $amostra) {
                $quando = $this->horarioRecente();
                $this->entrar($amostra->pedido->user, $quando);
                Carbon::setTestNow($quando);
                $this->criarSolicitacao($amostra, $amostra->pedido->user);
            });
    }

    /* ------------------------------------------------------------------
     | Cadastros (dão variedade aos logs)
     * ------------------------------------------------------------------ */

    private function agendarCadastros(Carbon $inicio, User $ana, User $patricia): void
    {
        $this->agendar($this->diaUtil($inicio->copy()->addDays(9)), $ana, fn () => Cliente::create([
            'codigo_empresa' => 'C0016',
            'razao_social' => 'Construtora Horizonte Azul Ltda.',
            'nome_fantasia' => 'Horizonte Azul',
            'status' => true,
            'tipo' => 'Construtora',
            'grupo_fiscal' => 'Lucro Real',
            'tipo_empresa' => 'Matriz',
            'cnpj_cpf' => '45.987.321/0001-08',
            'endereco_completo' => 'Av. Brasil, 2150, Jardim Paulista, Limeira - SP, 13480-000',
            'telefone' => '(19) 3441-2200',
            'email' => 'compras@horizonteazul.example.com',
        ]));

        $this->agendar($this->diaUtil($inicio->copy()->addDays(23)), $ana, function () {
            $cliente = Cliente::where('codigo_empresa', 'C0003')->first();
            $cliente?->update(['telefone' => '(19) 3451-7788', 'email' => 'suprimentos@'.str($cliente->nome_fantasia ?? 'cliente')->slug().'.example.com']);
        });

        $this->agendar($this->diaUtil($inicio->copy()->addDays(41)), $ana, fn () => Produto::create([
            'codigo_produto' => '200.00057',
            'descricao' => 'LUVA NITRÍLICA VERDE CANO LONGO',
            'familia' => '020 - EPI',
            'subfamilia' => '023 - MAOS',
            'grupo' => '007 - EQUIPAMENTOS DE PROTEÇÃO INDIVIDUAL',
            'marca' => 'VOLK',
            'ncm' => '40151900',
            'ca' => '33641',
            'status' => true,
        ]));

        $this->agendar($this->diaUtil($inicio->copy()->addDays(44)), $ana, fn () => Produto::where('codigo_produto', '200.00057')->first()?->update(['marca' => 'VOLK DO BRASIL']));

        // a vendedora Patrícia saiu da empresa
        $this->agendar($this->diaUtil($inicio->copy()->addDays(72)), $ana, function () use ($patricia, $ana) {
            $patricia->fresh()->update(['status' => false]);
            $this->alterarMembros('Vendedores', $ana, remover: $patricia);
        });

        $this->agendar($this->diaUtil($inicio->copy()->addDays(105)), $ana, function () {
            Produto::where('codigo_produto', '110.30104')->first()?->update(['status' => false]);
        });

        $this->agendar($this->diaUtil($inicio->copy()->addDays(128)), $ana, fn () => Cliente::create([
            'codigo_empresa' => 'C0017',
            'razao_social' => 'Metalúrgica São Jorge S.A.',
            'nome_fantasia' => 'Metalúrgica São Jorge',
            'status' => true,
            'tipo' => 'Consumidor final',
            'grupo_fiscal' => 'Lucro Presumido',
            'tipo_empresa' => 'Filial',
            'cnpj_cpf' => '61.220.418/0002-37',
            'endereco_completo' => 'Rua Tiradentes, 980, Centro, Limeira - SP, 13480-082',
            'telefone' => '(19) 3442-9010',
            'email' => 'seguranca@saojorge.example.com',
        ]));

        // um vendedor novo entra na equipe de Piracicaba
        $this->agendar($this->diaUtil($inicio->copy()->addDays(140)), $ana, function () use ($ana) {
            $novo = User::create([
                'name' => 'Gabriel Santos',
                'email' => 'gabriel.santos@lojas360.test',
                'codigo_usuario' => 'gabriel.santos',
                'cargo' => 'representante',
                'estabelecimento_id' => 3,
                'status' => true,
                'password' => 'senha123',
            ]);
            $this->alterarMembros('Vendedores', $ana, incluir: $novo);
        });
    }

    /**
     * Inclui ou retira alguém do grupo, como a tela de grupos faz (fica no log).
     */
    private function alterarMembros(string $nomeGrupo, User $quem, ?User $incluir = null, ?User $remover = null): void
    {
        $grupo = Grupo::where('nome', $nomeGrupo)->first();
        if (! $grupo) {
            return;
        }

        $nome = fn (User $u) => $u->codigo_usuario.' ('.$u->name.')';
        $antes = $grupo->users()->get()->map($nome)->all();

        if ($incluir) {
            $grupo->users()->syncWithoutDetaching([$incluir->id]);
        }
        if ($remover) {
            $grupo->users()->detach($remover->id);
        }

        Log::registrarLista($grupo, 'membros', 'membros', $antes, $grupo->users()->get()->map($nome)->all());
    }
}
