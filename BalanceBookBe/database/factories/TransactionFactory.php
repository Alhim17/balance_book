<?php

namespace Database\Factories;

use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Transaction>
 */
class TransactionFactory extends Factory
{
    protected $model = Transaction::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'type' => fake()->randomElement(['income', 'expense']),
            'category' => fake()->randomElement(['Food', 'Transport', 'Salary', 'Bills']),
            'note' => fake()->optional()->sentence(3),
            'amount' => fake()->randomFloat(2, 1000, 1_000_000),
            'transaction_date' => now()->subDays(fake()->numberBetween(0, 60))->toDateString(),
        ];
    }

    public function income(): static
    {
        return $this->state(fn () => ['type' => 'income']);
    }

    public function expense(): static
    {
        return $this->state(fn () => ['type' => 'expense']);
    }
}
