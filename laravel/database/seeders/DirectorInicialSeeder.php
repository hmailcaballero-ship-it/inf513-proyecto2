<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Crea la primera cuenta de Director con DIRECTOR_EMAIL y DIRECTOR_PASSWORD de .env.
 * Sin esas variables no hace nada. Si la cuenta ya existe, no la modifica.
 */
class DirectorInicialSeeder extends Seeder
{
    public function run(): void
    {
        $datos = config('helpdesk.director');

        if (blank($datos['email']) || blank($datos['password'])) {
            $this->command?->warn('DirectorInicialSeeder: defina DIRECTOR_EMAIL y DIRECTOR_PASSWORD en .env para crear el Director inicial.');

            return;
        }

        $email = mb_strtolower(trim($datos['email']));

        if (User::where('email', $email)->exists()) {
            $this->command?->info("DirectorInicialSeeder: la cuenta {$email} ya existe; no se modifica.");

            return;
        }

        $director = new User([
            'name' => $datos['name'],
            'email' => $email,
            'password' => $datos['password'],
            'activo' => true,
        ]);
        $director->email_verified_at = now();
        $director->save();
        $director->assignRole('director');

        $this->command?->info("DirectorInicialSeeder: Director creado ({$email}).");
    }
}
