<?php

namespace App\Services;

/**
 * Firma dibujada (trazos de puntos, no una imagen): el servidor arma el SVG y así no se guarda nada ajeno.
 * La usan la conformidad del cliente en su portal y la firma en sitio que toma el técnico (obs. 47).
 */
class FirmaService
{
    /** Reglas de validación de los trazos bajo $prefijo (p. ej. 'firma.'). */
    public static function reglas(string $prefijo = '', bool $requerida = true): array
    {
        $r = $requerida ? 'required' : 'nullable';

        return [
            "{$prefijo}ancho" => [$requerida ? 'required' : "required_with:{$prefijo}trazos", 'integer', 'between:100,1200'],
            "{$prefijo}alto" => [$requerida ? 'required' : "required_with:{$prefijo}trazos", 'integer', 'between:50,600'],
            "{$prefijo}trazos" => [$r, 'array', 'min:1', 'max:80'],
            "{$prefijo}trazos.*" => ['required', 'array', 'min:2', 'max:600'],
            "{$prefijo}trazos.*.*" => ['required', 'array', 'size:2'],
            "{$prefijo}trazos.*.*.*" => ['required', 'numeric', 'between:-5,1300'],
        ];
    }

    /** data:image/svg+xml;base64,… listo para guardar en firma_cliente. */
    public static function svg(array $d): string
    {
        $trazos = collect($d['trazos'])->map(fn ($puntos) => 'M'.collect($puntos)->map(fn ($p) => round((float) $p[0], 1).' '.round((float) $p[1], 1))->implode(' L'));
        $svg = sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %d %d" width="%d" height="%d">%s</svg>',
            $d['ancho'], $d['alto'], $d['ancho'], $d['alto'],
            $trazos->map(fn ($t) => '<path d="'.$t.'" fill="none" stroke="#0D1638" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>')->implode(''),
        );

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
