<?php

namespace App\Http\Controllers;

use App\Models\Estado;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * CU8: estadísticas del negocio y de accesos para un rango de fechas. Todo se calcula
 * sobre los datos reales; los tiempos técnicos usan v_tramos_ticket (sin pausas).
 */
class ReporteController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $f = $request->validate([
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date', 'after_or_equal:desde'],
        ]);
        $hasta = CarbonImmutable::parse($f['hasta'] ?? today())->startOfDay();
        $desde = CarbonImmutable::parse($f['desde'] ?? $hasta->subDays(29))->startOfDay();
        if ($desde->diffInDays($hasta) > 366) {
            $desde = $hasta->subDays(366);
        }
        $rango = [$desde, $hasta->addDay()];

        return response()->json([
            'rango' => ['desde' => $desde->toDateString(), 'hasta' => $hasta->toDateString()],
            'tickets' => $this->tickets($rango),
            'serie' => $this->serie($desde, $hasta),
            'tecnicos' => $this->tecnicos($rango),
            'chatbot' => $this->chatbot($rango),
            'accesos' => $this->accesos($rango, $desde, $hasta),
        ]);
    }

    private function tickets(array $rango): array
    {
        $creados = DB::table('tickets')->whereBetween('created_at', $rango);
        $porCampo = fn (string $tabla, string $columna, string $etiqueta, string $vacio) => (clone $creados)
            ->leftJoin($tabla, "{$tabla}.id", '=', "tickets.{$columna}")
            ->selectRaw("COALESCE({$tabla}.{$etiqueta}, ?) AS etiqueta, count(*) AS total", [$vacio])
            ->groupBy("{$tabla}.{$etiqueta}")->orderByDesc('total')->get();

        $limites = config('helpdesk.sla_horas');
        $tiempos = DB::selectOne(<<<'SQL'
            SELECT count(*) AS resueltos,
                   ROUND(AVG(tecnico)::numeric, 2) AS horas_tecnicas,
                   ROUND(AVG(calendario)::numeric, 2) AS horas_calendario,
                   count(*) FILTER (WHERE cumple) AS dentro_plazo
            FROM (
              SELECT EXTRACT(EPOCH FROM (t.fecha_resolucion - t.created_at)) / 3600 AS calendario,
                     COALESCE((SELECT EXTRACT(EPOCH FROM SUM(v.duracion) FILTER (WHERE v.cuenta_tiempo)) / 3600
                               FROM v_tramos_ticket v WHERE v.ticket_id = t.id), 0) AS tecnico,
                     NOT EXISTS (
                       SELECT 1 FROM (
                         SELECT COALESCE(v.nivel, 1) AS nivel, SUM(v.duracion) FILTER (WHERE v.cuenta_tiempo) AS usado
                         FROM v_tramos_ticket v WHERE v.ticket_id = t.id GROUP BY 1
                       ) x WHERE x.usado > make_interval(hours => CASE x.nivel WHEN 1 THEN ?::int ELSE ?::int END)
                     ) AS cumple
              FROM tickets t
              WHERE t.fecha_resolucion >= ? AND t.fecha_resolucion < ?
            ) s
            SQL, [$limites[1], $limites[2], ...$rango]);

        $total = (clone $creados)->count();

        return [
            'creados' => $total,
            'resueltos' => (int) $tiempos->resueltos,
            'cancelados' => DB::table('historial_tickets')->where('accion', 'cancelado')->whereBetween('created_at', $rango)->count(),
            'en_curso' => (clone $creados)->whereIn('estado_id', Estado::idsNoFinales())->count(),
            'horas_tecnicas_promedio' => $tiempos->horas_tecnicas !== null ? (float) $tiempos->horas_tecnicas : null,
            'horas_calendario_promedio' => $tiempos->horas_calendario !== null ? (float) $tiempos->horas_calendario : null,
            'cumplimiento_plazo' => $tiempos->resueltos > 0 ? round($tiempos->dentro_plazo * 100 / $tiempos->resueltos, 1) : null,
            'por_estado' => $porCampo('estados', 'estado_id', 'nombre', 'Sin estado'),
            'por_prioridad' => $porCampo('prioridades', 'prioridad_id', 'nombre', 'Sin prioridad'),
            'por_categoria' => $porCampo('categorias', 'categoria_id', 'nombre', 'Sin categoría'),
            'escalamientos' => DB::table('escalamientos')->whereBetween('created_at', $rango)
                ->selectRaw('tipo, count(*) AS total')->groupBy('tipo')->pluck('total', 'tipo'),
            'derivaciones' => DB::table('derivaciones')->whereBetween('fecha_solicitud', $rango)
                ->selectRaw("CASE tipo WHEN 'A' THEN 'Técnica' ELSE 'Administrativa' END AS tipo, decision, count(*) AS total")
                ->groupBy('tipo', 'decision')->orderBy('tipo')->get(),
            'derivaciones_por_unidad' => DB::table('derivaciones')->join('unidades_externas', 'unidades_externas.id', '=', 'derivaciones.unidad_id')
                ->whereBetween('fecha_solicitud', $rango)
                ->selectRaw('unidades_externas.nombre AS etiqueta, count(*) AS total')
                ->groupBy('unidades_externas.nombre')->orderByDesc('total')->limit(10)->get(),
        ];
    }

    private function serie(CarbonImmutable $desde, CarbonImmutable $hasta): array
    {
        return DB::select(<<<'SQL'
            SELECT d::date AS fecha,
                   (SELECT count(*) FROM tickets WHERE created_at::date = d::date) AS creados,
                   (SELECT count(*) FROM tickets WHERE fecha_resolucion::date = d::date) AS resueltos
            FROM generate_series(?::date, ?::date, interval '1 day') AS d
            ORDER BY 1
            SQL, [$desde->toDateString(), $hasta->toDateString()]);
    }

    private function tecnicos(array $rango): array
    {
        return DB::select(<<<'SQL'
            SELECT u.id, u.name, r.name AS rol,
                   (SELECT count(DISTINCT h.ticket_id) FROM historial_tickets h
                     WHERE h.responsable_id = u.id AND h.created_at >= ? AND h.created_at < ?) AS atendidos,
                   (SELECT count(*) FROM historial_tickets h
                     WHERE h.usuario_id = u.id AND h.accion = 'resuelto' AND h.created_at >= ? AND h.created_at < ?) AS resueltos,
                   (SELECT count(*) FROM escalamientos e
                     WHERE e.origen_id = u.id AND e.tipo = 'escalamiento' AND e.created_at >= ? AND e.created_at < ?) AS escalados,
                   (SELECT count(*) FROM tickets t
                     WHERE t.responsable_id = u.id AND t.estado_id IN (SELECT id FROM estados WHERE NOT es_final)) AS en_curso
            FROM users u
            JOIN model_has_roles mr ON mr.model_id = u.id AND mr.model_type = ?
            JOIN roles r ON r.id = mr.role_id AND r.name IN ('soporte_n1', 'soporte_n2')
            ORDER BY resueltos DESC, u.name
            SQL, [...$rango, ...$rango, ...$rango, User::class]);
    }

    private function chatbot(array $rango): array
    {
        $porResultado = DB::table('conversaciones_chatbot')->whereBetween('fecha_inicio', $rango)
            ->selectRaw('resultado, count(*) AS total')->groupBy('resultado')->pluck('total', 'resultado');
        $finalizadas = $porResultado->except('en_curso')->sum();

        return [
            'conversaciones' => $porResultado->sum(),
            'por_resultado' => $porResultado,
            'tasa_autoresolucion' => $finalizadas > 0 ? round(($porResultado['resuelto'] ?? 0) * 100 / $finalizadas, 1) : null,
            'faq_mas_usadas' => DB::table('mensajes_chatbot')
                ->join('preguntas_frecuentes', 'preguntas_frecuentes.id', '=', 'mensajes_chatbot.faq_id')
                ->whereBetween('mensajes_chatbot.created_at', $rango)
                ->selectRaw('preguntas_frecuentes.pregunta AS etiqueta, count(*) AS total')
                ->groupBy('preguntas_frecuentes.pregunta')->orderByDesc('total')->limit(5)->get(),
        ];
    }

    private function accesos(array $rango, CarbonImmutable $desde, CarbonImmutable $hasta): array
    {
        $bitacora = DB::table('bitacora')->whereBetween('created_at', $rango);

        return [
            'inicios_sesion' => (clone $bitacora)->where('accion', 'login')
                ->selectRaw('resultado, count(*) AS total')->groupBy('resultado')->pluck('total', 'resultado'),
            'usuarios_distintos' => (clone $bitacora)->where('accion', 'login')->where('resultado', 'exito')->distinct()->count('usuario_id'),
            'accesos_denegados' => (clone $bitacora)->where('accion', 'acceso')->where('resultado', 'denegado')->count(),
            'serie_logins' => DB::select(<<<'SQL'
                SELECT d::date AS fecha,
                       count(b.id) FILTER (WHERE b.resultado = 'exito') AS exito,
                       count(b.id) FILTER (WHERE b.resultado <> 'exito') AS fallo
                FROM generate_series(?::date, ?::date, interval '1 day') AS d
                LEFT JOIN bitacora b ON b.accion = 'login' AND b.created_at::date = d::date
                GROUP BY 1 ORDER BY 1
                SQL, [$desde->toDateString(), $hasta->toDateString()]),
            'ips_con_fallos' => (clone $bitacora)->where('accion', 'login')->where('resultado', '<>', 'exito')
                ->selectRaw('host(direccion_ip) AS ip, count(*) AS total')->groupBy('direccion_ip')
                ->orderByDesc('total')->limit(5)->get(),
            'visitas' => DB::table('visitas')->join('paginas', 'paginas.id', '=', 'visitas.pagina_id')
                ->whereBetween('visitas.created_at', $rango)
                ->selectRaw('paginas.nombre AS etiqueta, count(*) AS total')
                ->groupBy('paginas.nombre')->orderByDesc('total')->limit(10)->get(),
            'visitas_totales' => (int) DB::table('paginas')->sum('contador_visitas'),
        ];
    }
}
