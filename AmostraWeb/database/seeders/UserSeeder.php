<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::table('users')->insert([
            'name' => 'Otávio Saturnino da Silva',
            'email' => 'otaviosaturnino22@gmail.com',
            'cargo' => 'admin',
            'codigo_usuario' => 'otavio.silva',
            'password' => '$2y$12$2ulto/QKDGrEGlIbfuypV.GPfFmxEctqdB4LR9G9drB.Fk55WNd9G',
            'estabelecimento_id'=>'1',
        ]);
    }
}
