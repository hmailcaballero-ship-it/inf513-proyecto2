<?php

namespace App\Http\Resources;

use App\Models\Ticket;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Ticket
 */
class TicketResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'codigo' => $this->codigo,
            'asunto' => $this->asunto,
            'descripcion' => $this->descripcion,
            'estado' => [
                'codigo' => $this->estado->codigo,
                'nombre' => $this->estado->nombre,
                'pausa_tiempo' => $this->estado->pausa_tiempo,
                'es_final' => $this->estado->es_final,
            ],
            'prioridad' => $this->prioridad ? ['codigo' => $this->prioridad->codigo, 'nombre' => $this->prioridad->nombre] : null,
            'categoria' => $this->categoria ? ['id' => $this->categoria->id, 'nombre' => $this->categoria->nombre] : null,
            'nivel_actual' => $this->nivel_actual,
            'usuario' => $this->whenLoaded('usuario', fn () => ['id' => $this->usuario->id, 'name' => $this->usuario->name, 'email' => $this->usuario->email]),
            'responsable' => $this->responsable ? ['id' => $this->responsable->id, 'name' => $this->responsable->name] : null,
            'plazo' => $this->getAttribute('plazo'),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'fecha_resolucion' => $this->fecha_resolucion?->toIso8601String(),
        ];
    }
}
