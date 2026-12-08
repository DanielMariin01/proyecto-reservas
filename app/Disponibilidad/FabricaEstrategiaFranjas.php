<?php

declare(strict_types=1);

namespace App\Disponibilidad;

use App\DatosTransferencia\SeleccionServicios;
use App\Models\Negocio;

/**
 * Elige la estrategia de generación de franjas según la configuración del
 * negocio/servicio (sección 5: "intervalo de franjas, por defecto igual a
 * la duración del servicio"). Con varios servicios, el intervalo explícito
 * es el del primero elegido; si ninguno define uno, el paso por defecto es
 * la duración total de la selección (EstrategiaFranjaPorDuracion).
 */
final class FabricaEstrategiaFranjas
{
    public function paraSeleccion(SeleccionServicios $seleccion): EstrategiaGeneracionFranjas
    {
        $negocio = Negocio::findOrFail($seleccion->negocioId());
        $intervalo = $seleccion->primero()->intervalo_franjas_minutos ?? $negocio->intervalo_franjas_minutos;

        if ($intervalo !== null) {
            return new EstrategiaFranjaFlexible($intervalo);
        }

        return new EstrategiaFranjaPorDuracion;
    }
}
