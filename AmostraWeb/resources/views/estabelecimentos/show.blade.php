@extends('layouts.app')

@section('title', $estabelecimento->razao_social.' - '.config('amostraweb.name'))

@section('texto','Estabelecimentos')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/layout/detalhes.css') }}">
<link rel="stylesheet" href="{{ asset('css/layout/table.css') }}">
@endpush

@section('content')
<div class="toolbar">
    <h1><a href="{{ route('estabelecimentos.index') }}">Estabelecimentos</a> › {{ $estabelecimento->razao_social }}</h1>
    @permite('estabelecimentos', 'editar')
    <a class="botao-toolbar" href="{{ route('estabelecimentos.edit',$estabelecimento) }}"><i class="fa-solid fa-pen" aria-hidden="true"></i> Editar estabelecimento</a>
    @endpermite
</div>

<div class="dados">
    <section class="card-secao" aria-labelledby="titulo-identificacao">
        <h2 id="titulo-identificacao"><i class="fa-solid fa-id-card" aria-hidden="true"></i> Identificação</h2>
        <div class="campos-secao">
            <div class="label-input">
                <label for="razao_social">Razão social</label>
                <input type="text" id="razao_social" readonly value="{{ $estabelecimento->razao_social }}">
            </div>
            <div class="label-input">
                <label for="cnpj">CNPJ</label>
                <input type="text" id="cnpj" readonly value="{{ $estabelecimento->cnpj }}">
            </div>
            <span class="badge-status {{ $estabelecimento->status ? 'ativo' : 'inativo' }}">
                <i class="fa-solid fa-circle" aria-hidden="true"></i>
                {{ $estabelecimento->status ? 'Ativo' : 'Inativo' }}
            </span>
            <div class="label-input">
                <label for="gestor">Gestor responsável</label>
                <input type="text" id="gestor" readonly value="{{ $estabelecimento->gestor ? $estabelecimento->gestor->name.' ('.$estabelecimento->gestor->codigo_usuario.')' : 'Sem gestor' }}">
            </div>
            <div class="label-input">
                <label for="pedidos">Pedidos</label>
                <input type="text" id="pedidos" readonly value="{{ $estabelecimento->pedidos_count }} no total · {{ $estabelecimento->pedidos_abertos_count }} em aberto">
            </div>
        </div>
    </section>

    <section class="card-secao" aria-labelledby="titulo-endereco">
        <h2 id="titulo-endereco"><i class="fa-solid fa-location-dot" aria-hidden="true"></i> Endereço</h2>
        <div class="campos-secao">
            <div class="label-input">
                <label for="rua">Rua</label>
                <input type="text" id="rua" readonly value="{{ $estabelecimento->rua ?: '-' }}">
            </div>
            <div class="label-input">
                <label for="numero">Número</label>
                <input type="text" id="numero" readonly value="{{ $estabelecimento->numero ?: '-' }}">
            </div>
            <div class="label-input">
                <label for="bairro">Bairro</label>
                <input type="text" id="bairro" readonly value="{{ $estabelecimento->bairro ?: '-' }}">
            </div>
            <div class="label-input">
                <label for="cidade">Cidade</label>
                <input type="text" id="cidade" readonly value="{{ $estabelecimento->cidade }}">
            </div>
            <div class="label-input">
                <label for="uf">Estado</label>
                <input type="text" id="uf" readonly value="{{ mb_strtoupper($estabelecimento->uf) }}">
            </div>
            <div class="label-input">
                <label for="cep">CEP</label>
                <input type="text" id="cep" readonly value="{{ $estabelecimento->cep ?: '-' }}">
            </div>
        </div>
    </section>

    <section class="card-secao" aria-labelledby="titulo-equipe">
        <h2 id="titulo-equipe"><i class="fa-solid fa-users" aria-hidden="true"></i> Equipe ({{ $estabelecimento->users->count() }})</h2>
        @if ($estabelecimento->users->isEmpty())
        <p class="texto-vazio">Nenhum usuário vinculado a este estabelecimento.</p>
        @else
        <table>
            <caption class="sr-only">Usuários do estabelecimento</caption>
            <thead>
                <tr>
                    <th scope="col">Nome</th>
                    <th scope="col">Cargo</th>
                    <th scope="col">Status</th>
                    @permite('usuarios')
                    <th scope="col" class="acoes">Ações</th>
                    @endpermite
                </tr>
            </thead>
            <tbody>
                @foreach ($estabelecimento->users as $usuario)
                <tr>
                    <td>{{ $usuario->name }} <span class="texto-secundario">{{ $usuario->codigo_usuario }}</span></td>
                    <td class="centro">{{ $usuario->cargo_nome }}</td>
                    <td class="centro"><span class="status status-{{ $usuario->status ? 'ativo' : 'inativo' }}">{{ $usuario->status ? 'Ativo' : 'Inativo' }}</span></td>
                    @permite('usuarios')
                    <td class="acoes">
                        <a href="{{ route('usuarios.show', $usuario) }}" title="Ver {{ $usuario->name }}"><i class="fa-solid fa-eye" aria-hidden="true"></i><span class="sr-only">Ver {{ $usuario->name }}</span></a>
                    </td>
                    @endpermite
                </tr>
                @endforeach
            </tbody>
        </table>
        @endif
    </section>
</div>
@endsection
