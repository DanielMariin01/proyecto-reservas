<?php

declare(strict_types=1);

namespace App\Disponibilidad;

use App\DatosTransferencia\SeleccionServicios;
use App\Disponibilidad\Concerns\GeneraFranjasPorPaso;
use App\Models\Profesional;
use Illuminate\Support\Collection;

/**
 * Intervalo de franjas por defecto (sección 5): el paso es la propia
 * duración del servicio (o, con varios servicios, la de la selección
 * completa). Corte de 45 min -> franjas cada 45 min.
 */
final class EstrategiaFranjaPorDuracion implements EstrategiaGeneracionFranjas
{
    use GeneraFranjasPorPaso;

    /**
     * @param  Collection<int, BloqueLibre>  $bloques
     * @return Collection<int, Franja>
     */
    public function generar(Collection $bloques, SeleccionServicios $seleccion, Profesional $profesional): Collection
    {
        return $this->generarConPaso($bloques, $profesional, $seleccion->duracionMinutos());
    }
}
