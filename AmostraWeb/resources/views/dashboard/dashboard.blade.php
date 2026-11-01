@extends('layouts.app')

@section('title', 'Dashboard - ' . config('amostraweb.name'))

@section('texto')
    Olá, {{ explode(' ', auth()->user()->name)[0] }}!
@endsection

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/layout/table.css') }}">
    <link rel="stylesheet" href="{{ asset('css/log/log.css') }}">
    <link rel="stylesheet" href="{{ asset('css/dashboard/dashboard.css') }}">
@endpush

@php
    $user = auth()->user();
    $escopo = $user->isAdmin() ? 'de todos os estabelecimentos'
        : ($user->isGestor() ? 'dos estabelecimentos sob sua gestão' : 'dos seus pedidos');
    $maiorMes = max(1, $meses->max('total'));
    $series = [
        'aprovada' => 'Aprovadas',
        'reprovada' => 'Reprovadas',
        'cancelada' => 'Canceladas',
        'em_aberto' => 'Em avaliação',
    ];
@endphp

@section('content')
<div class="toolbar">
    <div>
        <h1>Dashboard</h1>
        <p class="subtitulo-pagina">Visão {{ $escopo }} · {{ now()->translatedFormat('l, d \d\e F \d\e Y') }}</p>
    </div>
    @permite('pedidos', 'criar')
    <a href="{{ route('pedidos.create') }}" class="botao-toolbar">
        <i class="fa-solid fa-plus" aria-hidden="true"></i> Novo pedido
    </a>
    @endpermite
</div>

{{-- ============ NÚMEROS DO DIA ============ --}}
<section aria-labelledby="titulo-resumo">
    <h2 id="titulo-resumo" class="sr-only">Resumo</h2>
    <ul class="cards-resumo">
        <li>
            <a class="card-resumo" href="{{ route('amostras.index', ['status' => 'em_analise']) }}">
                <span class="icone-resumo azul" aria-hidden="true"><i class="fa-solid fa-flask"></i></span>
                <span><strong>{{ $resumo['em_analise'] }}</strong> amostras em análise</span>
            </a>
        </li>
        <li>
            <a class="card-resumo {{ $resumo['atrasadas'] > 0 ? 'destaque-vermelho' : '' }}" href="{{ route('amostras.index', ['prazo' => 'vencido']) }}">
                <span class="icone-resumo vermelho" aria-hidden="true"><i class="fa-solid fa-triangle-exclamation"></i></span>
                <span><strong>{{ $resumo['atrasadas'] }}</strong> com prazo vencido</span>
            </a>
        </li>
        <li>
            <a class="card-resumo" href="{{ route('amostras.index', ['prazo' => 'proximo']) }}">
                <span class="icone-resumo laranja" aria-hidden="true"><i class="fa-solid fa-hourglass-half"></i></span>
                <span><strong>{{ $resumo['vencendo'] }}</strong> vencem em até {{ $diasAlerta }} dias</span>
            </a>
        </li>
        <li>
            <a class="card-resumo" href="{{ route('pedidos.index', ['status' => 'aberto']) }}">
                <span class="icone-resumo cinza" aria-hidden="true"><i class="fa-solid fa-cart-shopping"></i></span>
                <span><strong>{{ $resumo['pedidos_abertos'] }}</strong> pedidos em aberto</span>
            </a>
        </li>
        <li>
            <a class="card-resumo {{ $decideSolicitacoes && $resumo['solicitacoes'] > 0 ? 'destaque-laranja' : '' }}" href="{{ route('solicitacoes-prazo.index') }}">
                <span class="icone-resumo laranja" aria-hidden="true"><i class="fa-solid fa-calendar-plus"></i></span>
                <span>
                    <strong>{{ $resumo['solicitacoes'] }}</strong>
                    {{ $decideSolicitacoes ? 'solicitações de prazo para você decidir' : 'solicitações de prazo suas em análise' }}
                </span>
            </a>
        </li>
    </ul>
</section>

<div class="paineis">
    {{-- ============ AMOSTRAS POR MÊS ============ --}}
    <section class="painel painel-2" aria-labelledby="titulo-meses">
        <h2 id="titulo-meses"><i class="fa-solid fa-chart-column" aria-hidden="true"></i> Amostras enviadas nos últimos {{ $meses->count() }} meses</h2>
        @if ($meses->sum('total') === 0)
        <p class="texto-vazio">Nenhuma amostra enviada nesse período.</p>
        @else
        <div class="grafico-colunas" aria-hidden="true">
            @foreach ($meses as $mes)
            <div class="coluna" title="{{ $mes['rotulo'] }}/{{ $mes['ano'] }}: {{ $mes['total'] }} amostras">
                <span class="coluna-total">{{ $mes['total'] }}</span>
                <div class="coluna-pilha" style="height: {{ round($mes['total'] / $maiorMes * 100) }}%">
                    @foreach (array_reverse($series, true) as $chave => $nome)
                    @if ($mes[$chave] > 0)
                    <span class="segmento segmento-{{ $chave }}" style="flex-grow: {{ $mes[$chave] }}"></span>
                    @endif
                    @endforeach
                </div>
                <span class="coluna-rotulo">{{ $mes['rotulo'] }}</span>
            </div>
            @endforeach
        </div>
        <ul class="legenda" aria-hidden="true">
            @foreach ($series as $chave => $nome)
            <li><span class="marcador segmento-{{ $chave }}"></span> {{ $nome }}</li>
            @endforeach
        </ul>
        {{-- os mesmos números em tabela, para leitores de tela --}}
        <table class="sr-only">
            <caption>Amostras enviadas por mês e resultado</caption>
            <thead>
                <tr>
                    <th scope="col">Mês</th>
                    <th scope="col">Total</th>
                    @foreach ($series as $nome)<th scope="col">{{ $nome }}</th>@endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($meses as $mes)
                <tr>
                    <th scope="row">{{ $mes['rotulo'] }}/{{ $mes['ano'] }}</th>
                    <td>{{ $mes['total'] }}</td>
                    @foreach ($series as $chave => $nome)<td>{{ $mes[$chave] }}</td>@endforeach
                </tr>
                @endforeach
            </tbody>
        </table>
        @endif
    </section>

    {{-- ============ TAXA DE APROVAÇÃO ============ --}}
    <section class="painel" aria-labelledby="titulo-aprovacao">
        <h2 id="titulo-aprovacao"><i class="fa-solid fa-circle-check" aria-hidden="true"></i> Aprovação nos últimos 90 dias</h2>
        @if ($aprovacao['taxa'] === null)
        <p class="texto-vazio">Ainda não há amostras aprovadas ou reprovadas nos últimos 90 dias.</p>
        @else
        <div class="medidor-area">
            <div class="medidor" style="--taxa: {{ $aprovacao['taxa'] }}" role="img" aria-label="{{ $aprovacao['taxa'] }}% das amostras avaliadas foram aprovadas">
                <span class="medidor-valor">{{ $aprovacao['taxa'] }}%</span>
                <span class="medidor-texto">aprovadas</span>
            </div>
            <dl class="medidor-detalhes">
                <div><dt><span class="marcador segmento-aprovada" aria-hidden="true"></span> Aprovadas</dt><dd>{{ $aprovacao['aprovadas'] }}</dd></div>
                <div><dt><span class="marcador segmento-reprovada" aria-hidden="true"></span> Reprovadas</dt><dd>{{ $aprovacao['reprovadas'] }}</dd></div>
            </dl>
        </div>
        @endif
    </section>

    {{-- ============ PRAZOS ============ --}}
    <section class="painel painel-metade" aria-labelledby="titulo-prazos">
        <h2 id="titulo-prazos">
            <i class="fa-solid fa-hourglass-half" aria-hidden="true"></i> Prazos vencidos ou nos próximos {{ $diasAlerta }} dias
            @if ($prazosProximos->isNotEmpty())
            <a class="painel-acao" href="{{ route('amostras.index', ['prazo' => 'vencido']) }}">Ver vencidas</a>
            @endif
        </h2>
        @if ($prazosProximos->isEmpty())
        <p class="texto-vazio"><i class="fa-solid fa-circle-check" aria-hidden="true"></i> Nenhuma amostra com prazo vencido ou próximo.</p>
        @else
        <ul class="lista-painel">
            @foreach ($prazosProximos as $amostra)
            @php
                $dias = (int) today()->diffInDays($amostra->prazo_avaliacao, false);
                $quando = match (true) { $dias < 0 => 'venceu há '.abs($dias).' '.(abs($dias) === 1 ? 'dia' : 'dias'), $dias === 0 => 'vence hoje', $dias === 1 => 'vence amanhã', default => 'vence em '.$dias.' dias' };
            @endphp
            <li>
                <a href="{{ route('amostras.show', $amostra) }}" class="item-painel">
                    <span class="item-principal">
                        <strong>Amostra {{ $amostra->codigo }}</strong> · {{ $amostra->produto->descricao }}
                        <span class="texto-secundario">{{ $amostra->pedido?->cliente?->razao_social ?? '-' }}</span>
                    </span>
                    <span class="prazo-etiqueta {{ $dias < 0 ? 'vencido' : ($dias <= 2 ? 'urgente' : '') }}">
                        <span>{{ $quando }}</span>
                        <span class="texto-secundario">{{ $amostra->prazo_avaliacao->format('d/m') }}</span>
                    </span>
                </a>
            </li>
            @endforeach
        </ul>
        @endif
    </section>

    {{-- ============ SOLICITAÇÕES ============ --}}
    <section class="painel painel-metade" aria-labelledby="titulo-solicitacoes">
        <h2 id="titulo-solicitacoes">
            <i class="fa-solid fa-calendar-plus" aria-hidden="true"></i>
            {{ $decideSolicitacoes ? 'Solicitações de prazo aguardando sua decisão' : 'Suas solicitações de prazo em análise' }}
            @permite('solicitacoes_prazo')
            <a class="painel-acao" href="{{ route('solicitacoes-prazo.index') }}">Ver todas</a>
            @endpermite
        </h2>
        @if ($solicitacoesLista->isEmpty())
        <p class="texto-vazio"><i class="fa-solid fa-circle-check" aria-hidden="true"></i> Nenhuma solicitação de prazo pendente.</p>
        @else
        <ul class="lista-painel">
            @foreach ($solicitacoesLista as $solicitacao)
            <li>
                <a href="{{ route('amostras.show', $solicitacao->amostra_id) }}#solicitacoes" class="item-painel">
                    <span class="item-principal">
                        <strong>Amostra {{ $solicitacao->amostra->codigo }}</strong> · {{ $solicitacao->solicitante->name }}
                        <span class="texto-secundario">{{ $solicitacao->amostra->pedido?->cliente?->razao_social ?? '-' }} · solicitada {{ $solicitacao->data_solicitacao->diffForHumans() }}</span>
                    </span>
                    <span class="prazo-etiqueta">
                        <span>{{ $solicitacao->prazo_atual->format('d/m') }} <i class="fa-solid fa-arrow-right" aria-hidden="true"></i><span class="sr-only"> para </span> {{ $solicitacao->novo_prazo->format('d/m') }}</span>
                        <span class="texto-secundario">{{ $decideSolicitacoes ? 'Responder' : 'Ver' }}</span>
                    </span>
                </a>
            </li>
            @endforeach
        </ul>
        @endif
    </section>

    {{-- ============ STATUS ============ --}}
    <section class="painel painel-terco" aria-labelledby="titulo-status">
        <h2 id="titulo-status"><i class="fa-solid fa-chart-simple" aria-hidden="true"></i> Amostras por status</h2>
        @if ($totalAmostras === 0)
        <p class="texto-vazio">Nenhuma amostra cadastrada ainda.</p>
        @else
        <ul class="barras">
            @foreach ($porStatus as $status => $quantidade)
            @php $porcentagem = round($quantidade / $totalAmostras * 100); @endphp
            <li>
                <a href="{{ route('amostras.index', ['status' => $status]) }}" class="barra-linha">
                    <span class="barra-rotulo">{{ \App\Models\Amostra::STATUS[$status] }}</span>
                    <span class="barra-trilho" aria-hidden="true"><span class="barra barra-{{ $status }}" style="width: {{ max($porcentagem, $quantidade > 0 ? 2 : 0) }}%"></span></span>
                    <span class="barra-valor">{{ $quantidade }}</span>
                </a>
            </li>
            @endforeach
        </ul>
        <p class="painel-rodape">{{ $totalAmostras }} amostras no total</p>
        @endif
    </section>

    {{-- ============ PRODUTOS ============ --}}
    <section class="painel painel-terco" aria-labelledby="titulo-produtos">
        <h2 id="titulo-produtos"><i class="fa-solid fa-tags" aria-hidden="true"></i> Produtos mais enviados</h2>
        @if ($produtos->isEmpty())
        <p class="texto-vazio">Nenhuma amostra enviada ainda.</p>
        @else
        <ol class="ranking">
            @foreach ($produtos as $linha)
            <li>
                <span class="ranking-posicao" aria-hidden="true">{{ $loop->iteration }}</span>
                <span class="ranking-nome">
                    {{ $linha['produto']->descricao }}
                    <span class="texto-secundario">{{ $linha['produto']->codigo_produto }} · {{ $linha['aprovadas'] }} {{ $linha['aprovadas'] === 1 ? 'aprovada' : 'aprovadas' }}</span>
                </span>
                <span class="ranking-valor">{{ $linha['total'] }} <span class="texto-secundario">{{ $linha['total'] === 1 ? 'amostra' : 'amostras' }}</span></span>
            </li>
            @endforeach
        </ol>
        @endif
    </section>

    {{-- ============ VENDEDORES ============ --}}
    @if ($vendedores->isNotEmpty())
    <section class="painel painel-vendedores" aria-labelledby="titulo-vendedores">
        <h2 id="titulo-vendedores"><i class="fa-solid fa-user-tie" aria-hidden="true"></i> Desempenho dos vendedores</h2>
        <table class="tabela-painel">
            <caption class="sr-only">Amostras enviadas e taxa de aprovação por vendedor</caption>
            <thead>
                <tr>
                    <th scope="col">Vendedor</th>
                    <th scope="col">Amostras</th>
                    <th scope="col">Aprovação</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($vendedores as $linha)
                <tr>
                    <td>
                        {{ $linha['vendedor']->name }}
                        @unless ($linha['vendedor']->status)<span class="texto-secundario">inativo</span>@endunless
                    </td>
                    <td class="centro">{{ $linha['total'] }} @if ($linha['em_aberto'])<span class="texto-secundario">{{ $linha['em_aberto'] }} em aberto</span>@endif</td>
                    <td>
                        @if ($linha['taxa'] === null)
                        <span class="texto-secundario">sem avaliações</span>
                        @else
                        <span class="taxa-linha">
                            <span class="barra-trilho" aria-hidden="true"><span class="barra barra-aprovada" style="width: {{ $linha['taxa'] }}%"></span></span>
                            {{ $linha['taxa'] }}%
                        </span>
                        @endif
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </section>
    @endif

    {{-- ============ ATIVIDADE RECENTE ============ --}}
    @if ($atividades->isNotEmpty())
    <section class="painel painel-largo" aria-labelledby="titulo-atividade">
        <h2 id="titulo-atividade">
            <i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i> Atividade recente
            <a class="painel-acao" href="{{ route('logs.index') }}">Ver todos os logs</a>
        </h2>
        <ol class="log-eventos atividades">
            @foreach ($atividades as $evento)
            @php $frase = $evento->frase(); @endphp
            <li>
                <a class="log-evento" href="{{ route('logs.show', $evento->id()) }}">
                    <span class="log-icone {{ $evento->categoria() }}" aria-hidden="true"><i class="fa-solid {{ $evento->icone() }}"></i></span>
                    <span class="log-corpo">
                        <span class="log-frase">
                            <strong class="{{ $evento->feitoPeloSistema() ? 'log-sistema' : '' }}">{{ $evento->autor() }}</strong>
                            {{ $frase['texto'] }}
                            @if ($frase['destaque'])<strong>{{ $frase['destaque'] }}</strong>@endif
                            {{ $frase['complemento'] }}
                        </span>
                    </span>
                    <span class="log-lado">
                        <time datetime="{{ $evento->quando->toIso8601String() }}">{{ $evento->quando->diffForHumans() }}</time>
                    </span>
                </a>
            </li>
            @endforeach
        </ol>
    </section>
    @endif
</div>
@endsection
