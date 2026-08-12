<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            // it_officer is one of the two roles valid with branch_id null
            // (both-branch scope) — see the role() states below for the
            // branch-scoped roles used in policy/authorization tests.
            'branch_id' => null,
            'role' => 'it_officer',
            'active' => true,
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function director(): static
    {
        return $this->state(fn () => ['role' => 'director', 'branch_id' => null]);
    }

    public function itOfficer(): static
    {
        return $this->state(fn () => ['role' => 'it_officer', 'branch_id' => null]);
    }

    public function branchManager(?Branch $branch = null): static
    {
        return $this->state(fn () => [
            'role' => 'branch_manager',
            'branch_id' => $branch?->id ?? Branch::factory(),
        ]);
    }

    public function salesStaff(?Branch $branch = null): static
    {
        return $this->state(fn () => [
            'role' => 'sales_staff',
            'branch_id' => $branch?->id ?? Branch::factory(),
        ]);
    }

    public function storekeeper(?Branch $branch = null): static
    {
        return $this->state(fn () => [
            'role' => 'storekeeper',
            'branch_id' => $branch?->id ?? Branch::factory(),
        ]);
    }
}
