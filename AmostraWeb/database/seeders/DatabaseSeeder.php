<?php

namespace Database\Seeders;

use App\Models\Log;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Dados de demonstração.
     * Uso: php artisan migrate:fresh --seed
     */
    public function run(): void
    {
        // cadastros base: entram direto, sem gerar logs
        Log::semAuditoriaAutomatica(fn () => $this->call([
            EstabelecimentoSeeder::class,
            UserSeeder::class,
            UsuarioExemploSeeder::class,
            ClienteSeeder::class,
            ProdutoSeeder::class,
            GrupoSeeder::class,
        ]));

        // seis meses de uso do sistema (pedidos, amostras, prazos e logs)
        $this->call(HistoricoSeeder::class);
    }
}
