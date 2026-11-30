<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Incremento 03 (docs/schema_v1_2_incremento_03.sql): recepción automática de las respuestas
 * de docentes por Gmail API. DDL literal de la referencia.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE derivaciones_docentes
              ADD COLUMN referencia_correo VARCHAR(255),
              ADD COLUMN origen_respuesta  VARCHAR(6),
              ADD COLUMN gmail_mensaje_id  VARCHAR(64);

            UPDATE derivaciones_docentes SET origen_respuesta = 'manual' WHERE respondido_at IS NOT NULL;

            ALTER TABLE derivaciones_docentes
              ADD CONSTRAINT derivaciones_docentes_referencia_uq UNIQUE (referencia_correo),
              ADD CONSTRAINT derivaciones_docentes_gmail_uq UNIQUE (gmail_mensaje_id),
              -- Sin respuesta: sin origen. Manual: sin mensaje de Gmail. Gmail: con su id de mensaje.
              -- (coalesce: con origen NULL la comparación sería NULL y el CHECK la aceptaría).
              ADD CONSTRAINT derivaciones_docentes_origen_ck CHECK (
                (respondido_at IS NULL AND origen_respuesta IS NULL AND gmail_mensaje_id IS NULL) OR
                (respondido_at IS NOT NULL AND coalesce(origen_respuesta, '') = 'manual' AND gmail_mensaje_id IS NULL) OR
                (respondido_at IS NOT NULL AND coalesce(origen_respuesta, '') = 'gmail' AND gmail_mensaje_id IS NOT NULL));
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE derivaciones_docentes
              DROP CONSTRAINT IF EXISTS derivaciones_docentes_origen_ck,
              DROP CONSTRAINT IF EXISTS derivaciones_docentes_gmail_uq,
              DROP CONSTRAINT IF EXISTS derivaciones_docentes_referencia_uq,
              DROP COLUMN IF EXISTS gmail_mensaje_id,
              DROP COLUMN IF EXISTS origen_respuesta,
              DROP COLUMN IF EXISTS referencia_correo;
            SQL);
    }
};
