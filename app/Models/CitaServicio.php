<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * @property int $precio
 * @property int $duracion_minutos
 * @property int $orden
 */
final class CitaServicio extends Pivot
{
    protected $table = 'cita_servicios';
}
