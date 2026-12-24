<?php

/*
 * Archivo: database/factories/UserFactory.php
 *
 * Fábrica de usuarios para tests: por defecto una cuenta ACTIVA de vendedor con
 * correo confirmado y contraseña "password". Estados: conRol(...), pendiente(),
 * inactiva() y unverified(). Los tests le agregan la línea cuando hace falta.
 */

namespace Database\Factories;

use App\Enums\EstadoCuenta;
use App\Enums\RolUsuario;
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
            'estado' => EstadoCuenta::ACTIVA,
            'roles' => [RolUsuario::VENDEDOR],
            'remember_token' => Str::random(10),
        ];
    }

    public function conRol(RolUsuario ...$roles): static
    {
        return $this->state(fn (array $attributes) => [
            'roles' => $roles,
        ]);
    }

    /**
     * Se registró sola y espera aprobación (sin roles).
     */
    public function pendiente(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado' => EstadoCuenta::PENDIENTE,
            'roles' => [],
        ]);
    }

    public function inactiva(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado' => EstadoCuenta::INACTIVA,
            'desactivado_en' => now(),
        ]);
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
}
