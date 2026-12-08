<?php

declare(strict_types=1);

namespace App\Disponibilidad;

use App\DatosTransferencia\SeleccionServicios;
use Carbon\CarbonImmutable;

/**
 * Sección 5, paso 7: descarta franjas anteriores a ahora + aviso mínimo.
 * Se compara contra la hora que ve el cliente (ya con el margen antes
 * aplicado), no contra el inicio interno de ocupación del bloque.
 */
final class ReglaAvisoMinimo implements ReglaFranja
{
    public function permite(Franja $franja, SeleccionServicios $seleccion, CarbonImmutable $ahora): bool
    {
        $horaVisible = $franja->ocupacionInicio->addMinutes($seleccion->margenAntesMinutos());
        $limite = $ahora->addMinutes($seleccion->avisoMinimoMinutos());

        return $horaVisible->greaterThanOrEqualTo($limite);
    }
}
