<?php

declare(strict_types=1);

namespace App\Disponibilidad;

use App\DatosTransferencia\SeleccionServicios;
use Carbon\CarbonImmutable;

/**
 * Sección 5, paso 6: descarta la franja si inicio + margen previo +
 * duración + margen posterior supera el fin del bloque.
 */
final class ReglaCabeEnBloque implements ReglaFranja
{
    public function permite(Franja $franja, SeleccionServicios $seleccion, CarbonImmutable $ahora): bool
    {
        $finOcupacion = $franja->ocupacionInicio
            ->addMinutes($seleccion->margenAntesMinutos())
            ->addMinutes($seleccion->duracionMinutos())
            ->addMinutes($seleccion->margenDespuesMinutos());

        return $finOcupacion->lessThanOrEqualTo($franja->finDelBloque);
    }
}
