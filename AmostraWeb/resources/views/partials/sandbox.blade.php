{{-- Aviso fixo enquanto o administrador vê o sistema como outro usuário (sandbox) --}}
@if (auth()->check() && session(\App\Http\Controllers\SandboxController::SESSAO))
<link rel="stylesheet" href="{{ asset('css/layout/sandbox.css') }}">
<div class="sandbox-faixa" role="region" aria-label="Modo sandbox">
    <i class="fa-solid fa-user-secret" aria-hidden="true"></i>
    <span>
        Sandbox: você está vendo o sistema como <strong>{{ auth()->user()->name }}</strong> ({{ auth()->user()->cargo_nome }}).
        Nada do que fizer aqui é salvo.
    </span>
    <form method="POST" action="{{ route('sandbox.sair') }}">
        @csrf
        <button type="submit">Sair do sandbox</button>
    </form>
</div>
@endif
