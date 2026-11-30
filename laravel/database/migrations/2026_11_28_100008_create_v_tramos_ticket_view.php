<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Sección 8 de docs/schema_v1_2.sql: vista de tramos de atención (CU6 / CU8).
 * Tiempo técnico = SUM(duracion) WHERE cuenta_tiempo.
 * cuenta_tiempo excluye pausas (aprobación, respuesta externa) y estados
 * finales (resuelto, cancelado), cuyo tramo abierto crecería sin límite.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE VIEW v_tramos_ticket AS
            SELECT h.ticket_id,
                   h.estado_id,
                   e.codigo       AS estado,
                   e.pausa_tiempo,
                   e.es_final,
                   (NOT e.pausa_tiempo AND NOT e.es_final) AS cuenta_tiempo,
                   h.nivel,
                   h.responsable_id,
                   h.created_at   AS inicio,
                   LEAD(h.created_at) OVER w AS fin,
                   COALESCE(LEAD(h.created_at) OVER w, now()) - h.created_at AS duracion
            FROM historial_tickets h
            JOIN estados e ON e.id = h.estado_id
            WINDOW w AS (PARTITION BY h.ticket_id ORDER BY h.created_at, h.id);
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP VIEW IF EXISTS v_tramos_ticket');
    }
};
