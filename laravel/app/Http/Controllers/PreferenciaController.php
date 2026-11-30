<?php

namespace App\Http\Controllers;

use App\Models\PreferenciaUsuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * CU2: tema visual (Niños, Jóvenes, Adultos), modo Día/Noche y accesibilidad (fuente y contraste).
 */
class PreferenciaController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $preferencia = PreferenciaUsuario::where('usuario_id', $request->user()->id)->first();

        return response()->json(['data' => $preferencia
            ? $preferencia->only(array_keys(PreferenciaUsuario::PREDETERMINADAS))
            : PreferenciaUsuario::PREDETERMINADAS]);
    }

    public function update(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'tema' => ['required', Rule::in(['ninos', 'jovenes', 'adultos'])],
            'modo_visual' => ['required', Rule::in(['dia', 'noche', 'auto'])],
            'tamano_fuente' => ['required', 'integer', 'between:80,200'],
            'contraste' => ['required', 'boolean'],
        ]);

        $preferencia = PreferenciaUsuario::updateOrCreate(['usuario_id' => $request->user()->id], $datos);

        return response()->json(['data' => $preferencia->only(array_keys(PreferenciaUsuario::PREDETERMINADAS))]);
    }
}
