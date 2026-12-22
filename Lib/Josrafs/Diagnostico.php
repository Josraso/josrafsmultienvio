<?php
/**
 * josrafsmultienvio
 * Copyright (C) 2026 Josra
 */

namespace FacturaScripts\Plugins\josrafsmultienvio\Lib\Josrafs;

use FacturaScripts\Core\Tools;

/**
 * Traduce lo que contesta el servidor de correo a qué ha fallado y qué hay que tocar.
 *
 * @author Josra
 */
class Diagnostico
{
    // el orden importa: un puerto cruzado con el cifrado también menciona "SSL operation failed"
    const PATRONES = [
        'jmv-diag-host' => '/getaddrinfo|name or service not known|no such host|could not resolve/i',
        'jmv-diag-cifrado' => '/wrong version number|unknown protocol|record layer failure|packet length too long/i',
        'jmv-diag-certificado' => '/certificate verify failed|peer certificate|certificate/i',
        'jmv-diag-acceso' => '/\b(535|534|530)\b|could not authenticate|authentication (failed|unsuccessful)|not accepted/i',
        'jmv-diag-puerto' => '/timed out|connection refused|network is unreachable|failed to connect|unable to connect/i',
    ];

    public static function explicar(string $registro, string $host = '', $puerto = ''): string
    {
        foreach (self::PATRONES as $clave => $patron) {
            if (1 !== preg_match($patron, $registro)) {
                continue;
            }

            // Google y Microsoft no aceptan la contraseña normal: es el fallo más habitual
            if ($clave === 'jmv-diag-acceso' && 1 === preg_match('/gmail|google|office365|outlook/i', $host)) {
                $clave = 'jmv-diag-acceso-app';
            }

            return Tools::trans($clave, ['%host%' => $host, '%puerto%' => (string)$puerto]);
        }

        $lineas = array_values(array_filter(array_map('trim', explode("\n", $registro))));
        return Tools::trans('jmv-diag-otro', ['%detalle%' => empty($lineas) ? '-' : end($lineas)]);
    }
}
