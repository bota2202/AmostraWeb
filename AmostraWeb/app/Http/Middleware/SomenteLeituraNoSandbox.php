<?php

namespace App\Http\Middleware;

use App\Http\Controllers\SandboxController;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * No sandbox o administrador só visualiza: salvar, excluir, aprovar... é bloqueado,
 * para não criar dados nem logs em nome de outra pessoa.
 */
class SomenteLeituraNoSandbox
{
    public function handle(Request $request, Closure $next): Response
    {
        $emSandbox = $request->hasSession() && $request->session()->has(SandboxController::SESSAO);

        if ($emSandbox && ! $request->isMethodSafe() && ! $request->routeIs('sandbox.sair', 'logout')) {
            return back()->with('error', 'Sandbox: você está só visualizando o sistema como '.$request->user()?->name.'. Nenhuma alteração é salva.');
        }

        return $next($request);
    }
}
