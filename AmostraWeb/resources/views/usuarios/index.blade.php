@extends('layouts.app')

@section('title','Usuários - '.config('amostraweb.name'))

@section('texto','Usuários')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/layout/table.css') }}">
<link rel="stylesheet" href="{{ asset('css/layout/filtros.css') }}">
@endpush

@php
    $temFiltro = array_filter($filtros, fn ($v) => $v !== null && $v !== '');
    $podeUsarSandbox = auth()->user()->isAdmin() && ! session(\App\Http\Controllers\SandboxController::SESSAO);
@endphp

@section('content')
<div class="toolbar">
    <h1>Usuários</h1>
    @permite('usuarios', 'criar')
    <a href="{{ route('usuarios.create') }}" class="botao-toolbar">
        <i class="fa-solid fa-plus" aria-hidden="true"></i> Novo usuário
    </a>
    @endpermite
</div>

<form method="GET" action="{{ route('usuarios.index') }}" class="filtros" role="search" aria-label="Filtrar usuários">
    <div class="filtro filtro-busca">
        <label for="busca">Buscar</label>
        <input type="search" id="busca" name="busca" value="{{ $filtros['busca'] ?? '' }}" placeholder="Nome, código de usuário ou e-mail">
    </div>
    <div class="filtro">
        <label for="cargo">Cargo</label>
        <select id="cargo" name="cargo">
            <option value="">Todos</option>
            @foreach (\App\Models\User::CARGOS as $valor => $nome)
            <option value="{{ $valor }}" @selected(($filtros['cargo'] ?? '') === $valor)>{{ $nome }}</option>
            @endforeach
        </select>
    </div>
    <div class="filtro">
        <label for="status">Status</label>
        <select id="status" name="status">
            <option value="">Todos</option>
            <option value="1" @selected(($filtros['status'] ?? '') === '1')>Ativos</option>
            <option value="0" @selected(($filtros['status'] ?? '') === '0')>Inativos</option>
        </select>
    </div>
    <div class="filtro-acoes">
        <button type="submit"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i> Filtrar</button>
        @if ($temFiltro)
        <a href="{{ route('usuarios.index') }}">Limpar</a>
        @endif
    </div>
</form>

<table>
    <caption class="sr-only">Lista de usuários</caption>
    <thead>
        <tr>
            <th scope="col">Nome</th>
            <th scope="col">E-mail</th>
            <th scope="col">Cargo</th>
            <th scope="col">Estabelecimento</th>
            <th scope="col">Status</th>
            <th scope="col" class="acoes">Ações</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($users as $user)
        <tr>
            <td>
                {{ $user->name }}
                <span class="texto-secundario">{{ $user->codigo_usuario }}</span>
            </td>
            {{-- o e-mail só quebra linha depois do @ --}}
            <td>{!! str_replace('@', '@<wbr>', e($user->email)) !!}</td>
            <td class="centro">{{ $user->cargo_nome }}</td>
            <td>{{ $user->estabelecimento?->razao_social ?? '-' }}</td>
            <td class="centro"><span class="status status-{{ $user->status ? 'ativo' : 'inativo' }}">{{ $user->status ? 'Ativo' : 'Inativo' }}</span></td>
            <td class="acoes">
                <a href="{{ route('usuarios.show', $user) }}" title="Ver {{ $user->name }}"><i class="fa-solid fa-eye" aria-hidden="true"></i><span class="sr-only">Ver {{ $user->name }}</span></a>
                @permite('usuarios', 'editar')
                <a href="{{ route('usuarios.edit', $user) }}" title="Editar {{ $user->name }}"><i class="fa-solid fa-pen" aria-hidden="true"></i><span class="sr-only">Editar {{ $user->name }}</span></a>
                @endpermite
                @if ($podeUsarSandbox && ! $user->is(auth()->user()))
                <form method="POST" action="{{ route('usuarios.sandbox', $user) }}">
                    @csrf
                    <button type="submit" title="Ver o sistema como {{ $user->name }} (sandbox)"><i class="fa-solid fa-user-secret" aria-hidden="true"></i><span class="sr-only">Ver o sistema como {{ $user->name }} (sandbox)</span></button>
                </form>
                @endif
            </td>
        </tr>
        @empty
        <tr>
            <td colspan="6" class="vazio">{{ $temFiltro ? 'Nenhum usuário encontrado com esses filtros.' : 'Nenhum usuário cadastrado.' }}</td>
        </tr>
        @endforelse
    </tbody>
</table>
{{ $users->links() }}
@endsection
