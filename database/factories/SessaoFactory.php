<?php

namespace Database\Factories;

use App\Models\Sessao;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Sessao>
 */
class SessaoFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
{
    return [
        'nome' => fake()->word(),
        'status' => Sessao::STATUS_ENCERRADO,
        'codigo_acesso' => fake()->numerify('###'),
    ];
}
}
