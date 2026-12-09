<?php

namespace Database\Factories;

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
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            // Con AceptoTerminos en todo el grupo web, un usuario sin aceptar
            // queda frenado en cualquier pantalla: el de los tests acepta.
            'terminos_version' => config('legales.version'),
            'terminos_aceptados_en' => now(),
            // Lo mismo con RequiereAutorizacion: el de los tests ya está autorizado.
            'autorizado_en' => now(),
        ];
    }

    /** Una cuenta recién registrada, que espera que un administrador la autorice. */
    public function sinAutorizar(): static
    {
        return $this->state(['autorizado_en' => null]);
    }

    public function admin(): static
    {
        return $this->state(['es_admin' => true]);
    }

    /** Una cuenta que no aceptó la versión vigente de los términos. */
    public function sinAceptarTerminos(): static
    {
        return $this->state(['terminos_version' => null, 'terminos_aceptados_en' => null]);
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

    /**
     * Indicate that the model has two-factor authentication configured.
     */
    public function withTwoFactor(): static
    {
        return $this->state(fn (array $attributes) => [
            'two_factor_secret' => encrypt('secret'),
            'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code-1'])),
            'two_factor_confirmed_at' => now(),
        ]);
    }
}
