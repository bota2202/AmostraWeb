<?php

namespace App\Http\Controllers;

use App\Models\Amostra;
use App\Models\Log;
use App\Models\Pedido;
use App\Models\Produto;
use App\Models\Solicitacao_Prazo;
use App\Models\User;
use App\Support\EventoLog;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Dashboard inicial (RF003 / RF004): números do dia, alertas de prazo (RF030),
 * solicitações pendentes (RF031) e indicadores, sempre no escopo do usuário (RN017).
 */
class DashboardController extends Controller
{
    private const MESES = 6;

    public function showDashboard(Request $request)
    {
        $user = $request->user();
        $diasAlerta = (int) config('amostraweb.dias_alerta_prazo', 7);
        $amostras = fn () => Amostra::query()->visivelPara($user);

        // gestores (do estabelecimento) e administradores decidem solicitações de prazo
        $decideSolicitacoes = $user->isAdmin() || ($user->isGestor() && $user->temPermissao('solicitacoes_prazo', 'aprovar'));
        $solicitacoes = $decideSolicitacoes
            ? Solicitacao_Prazo::query()->aguardandoDecisaoDe($user)
            : Solicitacao_Prazo::query()->where('solicitante_id', $user->id)->where('situacao', 'pendente');

        $porStatus = $amostras()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        // resultado das avaliações dos últimos 90 dias
        $avaliadas = $amostras()->whereIn('status', ['aprovada', 'reprovada'])
            ->where('updated_at', '>=', now()->subDays(90))
            ->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $totalAvaliadas = (int) $avaliadas->sum();

        return view('dashboard.dashboard', [
            'resumo' => [
                'em_analise' => (int) ($porStatus['em_analise'] ?? 0),
                'atrasadas' => $amostras()->atrasadas()->count(),
                'vencendo' => $amostras()->where('status', 'em_analise')
                    ->whereDate('prazo_avaliacao', '>=', today())
                    ->whereDate('prazo_avaliacao', '<=', today()->addDays($diasAlerta))->count(),
                'pedidos_abertos' => Pedido::query()->visivelPara($user)->where('status', 'aberto')->count(),
                'solicitacoes' => (clone $solicitacoes)->count(),
            ],
            'porStatus' => collect(Amostra::STATUS)->map(fn ($nome, $status) => (int) ($porStatus[$status] ?? 0)),
            'totalAmostras' => (int) $porStatus->sum(),
            'aprovacao' => [
                'aprovadas' => (int) ($avaliadas['aprovada'] ?? 0),
                'reprovadas' => (int) ($avaliadas['reprovada'] ?? 0),
                'taxa' => $totalAvaliadas > 0 ? (int) round(($avaliadas['aprovada'] ?? 0) / $totalAvaliadas * 100) : null,
            ],
            'meses' => $this->amostrasPorMes($user),
            'produtos' => $this->produtosMaisEnviados($user),
            'vendedores' => $user->isVendedor() ? collect() : $this->desempenhoVendedores($user),
            'prazosProximos' => $amostras()->emAberto()
                ->whereDate('prazo_avaliacao', '<=', today()->addDays($diasAlerta))
                ->with(['produto', 'pedido.cliente'])
                ->orderBy('prazo_avaliacao')
                ->limit(6)
                ->get(),
            'solicitacoesLista' => $solicitacoes->with(['amostra.pedido.cliente', 'solicitante'])->oldest('data_solicitacao')->limit(6)->get(),
            'atividades' => $user->temPermissao('logs') ? $this->atividadesRecentes() : collect(),
            'decideSolicitacoes' => $decideSolicitacoes,
            'diasAlerta' => $diasAlerta,
        ]);
    }

    /**
     * Amostras enviadas em cada um dos últimos meses, separadas pelo resultado.
     *
     * @return Collection<string, array{rotulo: string, total: int, aprovada: int, reprovada: int, cancelada: int, em_aberto: int}>
     */
    private function amostrasPorMes(User $user): Collection
    {
        $inicio = today()->startOfMonth()->subMonths(self::MESES - 1);

        $meses = collect(range(0, self::MESES - 1))->mapWithKeys(fn ($i) => [
            $inicio->copy()->addMonths($i)->format('Y-m') => [
                'rotulo' => ucfirst($inicio->copy()->addMonths($i)->translatedFormat('M')),
                'ano' => $inicio->copy()->addMonths($i)->format('Y'),
                'total' => 0, 'aprovada' => 0, 'reprovada' => 0, 'cancelada' => 0, 'em_aberto' => 0,
            ],
        ]);

        Amostra::query()->visivelPara($user)
            ->whereHas('pedido', fn ($q) => $q->whereDate('data_emissao', '>=', $inicio))
            ->with('pedido:id,data_emissao')
            ->get(['id', 'pedido_id', 'status'])
            ->each(function (Amostra $amostra) use (&$meses) {
                $mes = $amostra->pedido->data_emissao->format('Y-m');
                if (! $meses->has($mes)) {
                    return;
                }
                $grupo = in_array($amostra->status, Amostra::STATUS_EM_ABERTO, true) ? 'em_aberto' : $amostra->status;
                $dados = $meses[$mes];
                $dados[$grupo]++;
                $dados['total']++;
                $meses[$mes] = $dados;
            });

        return $meses;
    }

    /**
     * Os produtos com mais amostras enviadas e quantas foram aprovadas.
     */
    private function produtosMaisEnviados(User $user): Collection
    {
        $linhas = Amostra::query()->visivelPara($user)
            ->selectRaw("produto_id, COUNT(*) as total, SUM(CASE WHEN status = 'aprovada' THEN 1 ELSE 0 END) as aprovadas")
            ->groupBy('produto_id')
            ->orderByDesc('total')
            ->limit(5)
            ->get();

        $produtos = Produto::whereKey($linhas->pluck('produto_id'))->get(['id', 'codigo_produto', 'descricao'])->keyBy('id');

        return $linhas->map(fn ($linha) => [
            'produto' => $produtos[$linha->produto_id] ?? null,
            'total' => (int) $linha->total,
            'aprovadas' => (int) $linha->aprovadas,
        ])->filter(fn ($linha) => $linha['produto']);
    }

    /**
     * Amostras e taxa de aprovação de cada vendedor (gestores e administradores).
     */
    private function desempenhoVendedores(User $user): Collection
    {
        $linhas = Amostra::query()->visivelPara($user)
            ->join('pedidos', 'pedidos.id', '=', 'amostras.pedido_id')
            ->selectRaw("pedidos.user_id, COUNT(*) as total,
                SUM(CASE WHEN amostras.status = 'aprovada' THEN 1 ELSE 0 END) as aprovadas,
                SUM(CASE WHEN amostras.status = 'reprovada' THEN 1 ELSE 0 END) as reprovadas,
                SUM(CASE WHEN amostras.status IN ('em_analise', 'atrasada') THEN 1 ELSE 0 END) as em_aberto")
            ->groupBy('pedidos.user_id')
            ->orderByDesc('total')
            ->limit(6)
            ->get();

        $vendedores = User::whereKey($linhas->pluck('user_id'))->get(['id', 'name', 'status'])->keyBy('id');

        return $linhas->map(function ($linha) use ($vendedores) {
            $avaliadas = $linha->aprovadas + $linha->reprovadas;

            return [
                'vendedor' => $vendedores[$linha->user_id] ?? null,
                'total' => (int) $linha->total,
                'em_aberto' => (int) $linha->em_aberto,
                'taxa' => $avaliadas > 0 ? (int) round($linha->aprovadas / $avaliadas * 100) : null,
            ];
        })->filter(fn ($linha) => $linha['vendedor']);
    }

    /**
     * Últimas ações no sistema (sem entradas e saídas, que só fariam volume).
     */
    private function atividadesRecentes(): Collection
    {
        $lotes = Log::query()
            ->whereNotIn('acao', ['login', 'logout', 'login_falhou', 'senha_codigo'])
            ->select('lote')
            ->selectRaw('MAX(data_hora) as ultima_data, MAX(id) as ultimo_id')
            ->groupBy('lote')
            ->orderByDesc('ultima_data')
            ->orderByDesc('ultimo_id')
            ->limit(6)
            ->pluck('lote');

        return EventoLog::deLogs(Log::with('user')->whereIn('lote', $lotes)->get())
            ->sort(fn (EventoLog $a, EventoLog $b) => [$b->quando, $b->id()] <=> [$a->quando, $a->id()])
            ->values();
    }
}
