<?php

namespace App\Http\Controllers;

use App\Models\Estabelecimento;
use App\Models\User;
use App\Http\Requests\ChangeStatusRequest;
use App\Http\Requests\StoreEstabelecimentoRequest;
use App\Http\Requests\UpdateEstabelecimentoRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class EstabelecimentoController extends Controller
{
    /**
     * Lista com busca e filtro de status.
     */
    public function index(Request $request)
    {
        $filtros = $request->only(['busca', 'status']);
        $termo = $filtros['busca'] ?? null;

        $estabelecimentos=Estabelecimento::with('gestor')
            ->withCount('users')
            ->when($termo, fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('razao_social', 'like', "%{$termo}%")
                ->orWhere('cnpj', 'like', "%{$termo}%")
                ->orWhere('cidade', 'like', "%{$termo}%")))
            ->when(isset($filtros['status']) && $filtros['status'] !== '', fn (Builder $q) => $q->where('status', (bool) $filtros['status']))
            ->orderBy('razao_social')
            ->paginate($this->porPagina())
            ->withQueryString();

        return view('estabelecimentos.index',[
            'estabelecimentos'=>$estabelecimentos,
            'filtros'=>$filtros,
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return view('estabelecimentos.create',[
            'gestores'=>$this->gestores(),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreEstabelecimentoRequest $request)
    {
        $estabelecimento = Estabelecimento::create($request->validated());
        return redirect()->route('estabelecimentos.show', $estabelecimento)->with('success', 'Estabelecimento '.$estabelecimento->razao_social.' cadastrado.');
    }

    /**
     * Display the specified resource.
     */
    public function show(Estabelecimento $estabelecimento)
    {
        $estabelecimento->load(['gestor', 'users' => fn ($q) => $q->orderBy('cargo')->orderBy('name')])
            ->loadCount(['pedidos', 'pedidos as pedidos_abertos_count' => fn (Builder $q) => $q->where('status', 'aberto')]);

        return view('estabelecimentos.show',[
            'estabelecimento'=>$estabelecimento,
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Estabelecimento $estabelecimento)
    {
        return view('estabelecimentos.edit',[
            'gestores'=>$this->gestores($estabelecimento->gestor_id),
            'estabelecimento'=>$estabelecimento,
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateEstabelecimentoRequest $request, Estabelecimento $estabelecimento)
    {
        $estabelecimento->update($request->validated());
        return redirect()->route('estabelecimentos.show', $estabelecimento)->with('success', 'Estabelecimento '.$estabelecimento->razao_social.' atualizado.');
    }

    /**
     * Ativa ou inativa o estabelecimento.
     */
    public function alterarStatus(ChangeStatusRequest $request, Estabelecimento $estabelecimento)
    {
        $estabelecimento->update($request->validated());
        $texto = $estabelecimento->status ? 'ativado' : 'inativado';
        return redirect()->route('estabelecimentos.edit', $estabelecimento)->with('success', 'Estabelecimento '.$texto.' com sucesso');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Estabelecimento $estabelecimento)
    {
        if ($estabelecimento->users()->exists() || $estabelecimento->pedidos()->exists()) {
            return back()->with('error', 'Não é possível excluir: o estabelecimento possui usuários ou pedidos vinculados. Inative-o em vez de excluir.');
        }

        $nome = $estabelecimento->razao_social;
        $estabelecimento->delete();
        return redirect()->route('estabelecimentos.index')->with('success', 'Estabelecimento '.$nome.' excluído.');
    }

    /**
     * Gestores que podem ser escolhidos (ativos, mais o atual mesmo se inativo).
     */
    private function gestores(?int $atual = null)
    {
        return User::where('cargo', 'gestor')
            ->where(fn (Builder $q) => $q->where('status', true)->orWhere('id', $atual))
            ->orderBy('name')
            ->get();
    }
}
