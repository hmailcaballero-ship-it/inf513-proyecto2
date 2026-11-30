<?php

namespace App\Support;

/**
 * Convierte texto libre en una consulta to_tsquery segura: palabras de 3 o más
 * caracteres (letras y números), unidas con OR y con coincidencia por prefijo.
 */
final class TextoBusqueda
{
    public static function tsquery(string $texto): ?string
    {
        preg_match_all('/[\p{L}\p{N}]{3,}/u', mb_strtolower($texto), $coincidencias);
        $palabras = array_slice(array_values(array_unique($coincidencias[0])), 0, 12);

        return $palabras ? implode(' | ', array_map(fn (string $p) => $p.':*', $palabras)) : null;
    }

    /** Patrón LIKE escapado para búsquedas por fragmento. */
    public static function like(string $texto): string
    {
        return '%'.addcslashes(mb_strtolower(trim($texto)), '\\%_').'%';
    }
}
