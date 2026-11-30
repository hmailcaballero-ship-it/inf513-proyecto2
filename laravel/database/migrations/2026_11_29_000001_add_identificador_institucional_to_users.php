<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Incremento 01 sobre el esquema v1.2 (docs/schema_v1_2_incremento_01.sql): identificador
 * institucional declarado por el usuario según su perfil. Columna opcional para conservar
 * a los usuarios existentes; único dentro de cada perfil sin distinguir mayúsculas.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE users ADD COLUMN identificador_institucional VARCHAR(50);

            ALTER TABLE users ADD CONSTRAINT users_identificador_no_vacio_ck
              CHECK (identificador_institucional IS NULL OR btrim(identificador_institucional) <> '');

            CREATE UNIQUE INDEX users_identificador_perfil_uq
              ON users (perfil_id, lower(identificador_institucional))
              WHERE identificador_institucional IS NOT NULL;

            COMMENT ON COLUMN users.identificador_institucional IS
              'Registro universitario, código docente o código de funcionario declarado por el usuario según su perfil. No verificado institucionalmente.';
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP INDEX IF EXISTS users_identificador_perfil_uq;
            ALTER TABLE users DROP CONSTRAINT IF EXISTS users_identificador_no_vacio_ck;
            ALTER TABLE users DROP COLUMN IF EXISTS identificador_institucional;
            SQL);
    }
};
