<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;

/**
 * Grupo de permissões (ex.: "Vendedores").
 * Os membros recebem as permissões do grupo (é a única forma de dar permissões).
 */
class Grupo extends Model
{
    use Auditavel;

    protected string $moduloAuditoria = 'permissoes';

    protected $table = 'grupos';

    protected $fillable = [
        'nome',
        'descricao',
    ];

    public function users()
    {
        return $this->belongsToMany(User::class, 'grupo_usuarios', 'grupo_id', 'user_id')
            ->withTimestamps();
    }

    public function permissoes()
    {
        return $this->belongsToMany(Permissao::class, 'grupo_permissoes', 'grupo_id', 'permissao_id')
            ->withTimestamps();
    }
}
