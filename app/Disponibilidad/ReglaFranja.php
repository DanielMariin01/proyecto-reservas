<?php

declare(strict_types=1);

namespace App\Disponibilidad;

use App\DatosTransferencia\SeleccionServicios;
use Carbon\CarbonImmutable;

interface ReglaFranja
{
    public function permite(Franja $franja, SeleccionServicios $seleccion, CarbonImmutable $ahora): bool;
}
