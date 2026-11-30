<?php

namespace App\Services\Tickets;

use App\Models\Estado;
use App\Models\User;

/**
 * CU4: enrutamiento automático. Elige al técnico activo del rol con menos tickets en curso.
 */
class AsignadorTickets
{
    public function elegir(string $rol): ?User
    {
        $enCurso = Estado::idsNoFinales();

        return User::role($rol)
            ->where('activo', true)
            ->withCount(['ticketsAsignados as carga' => fn ($q) => $q->whereIn('estado_id', $enCurso)])
            ->orderBy('carga')
            ->orderBy('id')
            ->first();
    }

    public function rolDeNivel(int $nivel): string
    {
        return $nivel === 2 ? 'soporte_n2' : 'soporte_n1';
    }
}
