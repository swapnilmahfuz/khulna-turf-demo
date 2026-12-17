<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    protected $model = User::class;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'login' => '01'.fake()->unique()->numerify('7########'),
            'password' => 'password-12345',
            'role' => 'staff',
            'is_active' => true,
        ];
    }

    public function owner(): static
    {
        return $this->state(['role' => 'owner']);
    }

    public function staff(): static
    {
        return $this->state(['role' => 'staff']);
    }

    public function partner(): static
    {
        return $this->state(['role' => 'partner']);
    }

    public function pos(): static
    {
        return $this->state(['role' => 'pos_operator']);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
