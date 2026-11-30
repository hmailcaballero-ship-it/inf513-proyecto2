<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Sección 7 de docs/schema_v1_2.sql: triggers.
 * OR REPLACE: db:wipe elimina los triggers con sus tablas, pero no las funciones.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION fn_incrementar_contador_visitas() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
              UPDATE paginas SET contador_visitas = contador_visitas + 1 WHERE id = NEW.pagina_id;
              RETURN NEW;
            END $$;
            CREATE TRIGGER trg_visitas_contador AFTER INSERT ON visitas
              FOR EACH ROW EXECUTE FUNCTION fn_incrementar_contador_visitas();

            CREATE OR REPLACE FUNCTION fn_registro_inmutable() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
              RAISE EXCEPTION 'La tabla % es de solo inserción', TG_TABLE_NAME
                USING ERRCODE = 'insufficient_privilege';
            END $$;
            CREATE TRIGGER trg_historial_inmutable BEFORE UPDATE OR DELETE ON historial_tickets
              FOR EACH ROW EXECUTE FUNCTION fn_registro_inmutable();
            CREATE TRIGGER trg_bitacora_inmutable BEFORE UPDATE OR DELETE ON bitacora
              FOR EACH ROW EXECUTE FUNCTION fn_registro_inmutable();
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS trg_bitacora_inmutable ON bitacora;
            DROP TRIGGER IF EXISTS trg_historial_inmutable ON historial_tickets;
            DROP TRIGGER IF EXISTS trg_visitas_contador ON visitas;
            DROP FUNCTION IF EXISTS fn_registro_inmutable();
            DROP FUNCTION IF EXISTS fn_incrementar_contador_visitas();
            SQL);
    }
};
