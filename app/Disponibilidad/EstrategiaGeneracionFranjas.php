<?php

declare(strict_types=1);

namespace App\Disponibilidad;

use App\DatosTransferencia\SeleccionServicios;
use App\Models\Profesional;
use Illuminate\Support\Collection;

interface EstrategiaGeneracionFranjas
{
    /**
     * @param  Collection<int, BloqueLibre>  $bloques
     * @return Collection<int, Franja>
     */
    public function generar(Collection $bloques, SeleccionServicios $seleccion, Profesional $profesional): Collection;
}
