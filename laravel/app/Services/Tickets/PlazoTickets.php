<?php

namespace App\Services\Tickets;

use App\Models\Ticket;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Plazo técnico por nivel (N1 24 h, N2 48 h) calculado con v_tramos_ticket:
 * excluye las pausas (aprobación, respuesta externa) y los estados finales.
 */
class PlazoTickets
{
    /**
     * @param  Collection<int, Ticket>  $tickets  con la relación estado cargada
     * @return array<int, array<string, mixed>> por id de ticket
     */
    public function calcular(Collection $tickets): array
    {
        if ($tickets->isEmpty()) {
            return [];
        }

        $horas = DB::table('v_tramos_ticket')
            ->selectRaw('ticket_id, COALESCE(nivel, 1) AS nivel,
                COALESCE(EXTRACT(EPOCH FROM SUM(duracion) FILTER (WHERE cuenta_tiempo)), 0) / 3600 AS horas')
            ->whereIn('ticket_id', $tickets->pluck('id'))
            ->groupByRaw('ticket_id, COALESCE(nivel, 1)')
            ->get()
            ->groupBy('ticket_id');

        $limites = config('helpdesk.sla_horas');

        return $tickets->mapWithKeys(function (Ticket $ticket) use ($horas, $limites) {
            $nivel = $ticket->nivel_actual ?? 1;
            $porNivel = $horas->get($ticket->id, collect())->pluck('horas', 'nivel')->map(fn ($h) => round((float) $h, 2));
            $consumido = (float) ($porNivel[$nivel] ?? 0);
            $limite = $limites[$nivel];
            $final = $ticket->estado->es_final;

            return [$ticket->id => [
                'nivel' => $nivel,
                'limite_horas' => $limite,
                'consumido_horas' => $consumido,
                'restante_horas' => round($limite - $consumido, 2),
                'vencido' => ! $final && $consumido > $limite,
                'pausado' => $ticket->estado->pausa_tiempo,
                'por_nivel' => $porNivel->all(),
            ]];
        })->all();
    }

    public function deTicket(Ticket $ticket): array
    {
        return $this->calcular(collect([$ticket]))[$ticket->id];
    }
}
