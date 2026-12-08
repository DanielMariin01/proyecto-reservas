<?php

declare(strict_types=1);

namespace App\DatosTransferencia;

use App\Models\Cita;
use App\Models\Usuario;
use Carbon\CarbonImmutable;

final readonly class DatosReprogramacion
{
    /**
     * @param  ?list<int>  $nuevosServiciosIds  Null deja los servicios de la cita sin tocar (sección 4.3: cambiar la hora no implica cambiar qué se presta).
     */
    public function __construct(
        public Cita $cita,
        public CarbonImmutable $nuevoInicio,
        public ?Usuario $reprogramadaPor = null,
        public bool $forzar = false,
        public ?int $nuevoProfesionalId = null,
        public ?array $nuevosServiciosIds = null,
    ) {}
}
