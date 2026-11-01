<?php

namespace App\Http\Controllers;

use App\Models\Log;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Sandbox: o administrador vê o sistema como outro usuário, para conferir as permissões.
 * Enquanto estiver no sandbox nada é salvo (middleware SomenteLeituraNoSandbox).
 */
class SandboxController extends Controller
{
    // id do administrador que entrou no sandbox
    public const SESSAO = 'sandbox_admin_id';

    public function entrar(Request $request, User $usuario)
    {
        $admin = $request->user();
        abort_unless($admin->isAdmin(), 403, 'Só administradores podem usar o sandbox.');

        if ($usuario->is($admin)) {
            return back()->with('error', 'Escolha outro usuário para ver o sistema como ele.');
        }

        Log::registrar($usuario, 'sandbox', observacao: 'Visualizou o sistema como '.$usuario->name.' ('.$usuario->cargo_nome.')', modulo: 'usuarios');

        Auth::login($usuario);
        $request->session()->put(self::SESSAO, $admin->id);

        return redirect()->route('dashboard');
    }

    public function sair(Request $request)
    {
        $admin = User::find($request->session()->pull(self::SESSAO));

        // sem o administrador de volta (ex.: foi excluído), encerra a sessão
        if (! $admin) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('showLogin');
        }

        $visto = $request->user()->name;
        Auth::login($admin);

        return redirect()->route('usuarios.index')->with('success', 'Você saiu do sandbox de '.$visto.'.');
    }
}
