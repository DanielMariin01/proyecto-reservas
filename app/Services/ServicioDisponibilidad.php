<?php

declare(strict_types=1);

namespace App\Services;

use App\DatosTransferencia\SeleccionServicios;
use App\Disponibilidad\BloqueLibre;
use App\Disponibilidad\CadenaReglasFranja;
use App\Disponibilidad\FabricaEstrategiaFranjas;
use App\Disponibilidad\Franja;
use App\Disponibilidad\HoraDisponible;
use App\Disponibilidad\IntervalosOcupadosPorCitas;
use App\Models\Negocio;
use App\Models\Profesional;
use App\Models\Servicio;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

final class ServicioDisponibilidad
{
    public function __construct(
        private readonly FabricaEstrategiaFranjas $fabricaEstrategiaFranjas,
        private readonly CadenaReglasFranja $reglasFranja,
        private readonly IntervalosOcupadosPorCitas $intervalosOcupadosPorCitas,
    ) {}

    /**
     * @return Collection<int, HoraDisponible>
     */
    public function obtenerFranjasDisponibles(Profesional $profesional, Servicio|SeleccionServicios $servicio, CarbonImmutable $fecha): Collection
    {
        $seleccion = $this->seleccionDesde($servicio);

        $bloquesLibres = $profesional->obtenerBloquesLibres($fecha);

        foreach ($this->intervalosOcupadosPorCitas->paraProfesionalYFecha($profesional, $fecha) as $intervalo) {
            $bloquesLibres = BloqueLibre::restar($bloquesLibres, $intervalo->inicio, $intervalo->fin);
        }

        if ($bloquesLibres->isEmpty()) {
            return collect();
        }

        $estrategia = $this->fabricaEstrategiaFranjas->paraSeleccion($seleccion);
        $ahora = CarbonImmutable::now();

        return $estrategia
            ->generar($bloquesLibres, $seleccion, $profesional)
            ->filter(fn (Franja $franja): bool => $this->reglasFranja->permite($franja, $seleccion, $ahora))
            ->map(fn (Franja $franja): HoraDisponible => HoraDisponible::desdeFranja($franja, $seleccion))
            ->values();
    }

    /**
     * Sección 5, paso 8: con "cualquier profesional", unir las franjas de
     * todos los que prestan todos los servicios elegidos. Asignar al que
     * tenga menos citas ese día es responsabilidad de ServicioReservas (T5).
     *
     * @param  Collection<int, Profesional>  $profesionales
     * @return Collection<int, HoraDisponible>
     */
    public function obtenerFranjasParaCualquierProfesional(Collection $profesionales, Servicio|SeleccionServicios $servicio, CarbonImmutable $fecha): Collection
    {
        $seleccion = $this->seleccionDesde($servicio);

        return $profesionales
            ->flatMap(fn (Profesional $profesional) => $this->obtenerFranjasDisponibles($profesional, $seleccion, $fecha))
            ->sortBy(fn (HoraDisponible $hora): int => $hora->inicio->getTimestamp())
            ->values();
    }

    /**
     * API pública GET /disponibilidad?mes=: qué días del mes tienen al
     * menos una hora libre, para que el calendario deshabilite los demás.
     * Reutiliza el mismo cálculo día por día, sin duplicar el algoritmo;
     * no mira más allá de la ventana máxima del negocio.
     *
     * @return list<string>
     */
    public function obtenerDiasConDisponibilidadEnMes(
        Negocio $negocio,
        Servicio|SeleccionServicios $servicio,
        ?Profesional $profesional,
        string $mesTexto,
    ): array {
        $seleccion = $this->seleccionDesde($servicio);
        $primerDiaDelMes = CarbonImmutable::parse("{$mesTexto}-01", $negocio->zona_horaria)->startOfDay();
        $hoy = CarbonImmutable::now($negocio->zona_horaria)->startOfDay();
        $limite = $hoy->addDays($negocio->ventana_maxima_dias);

        $profesionales = $profesional !== null
            ? collect([$profesional])
            : $seleccion->profesionalesActivosQueOfrecenTodo();

        $dias = [];

        for ($dia = $primerDiaDelMes; $dia->month === $primerDiaDelMes->month; $dia = $dia->addDay()) {
            if ($dia->lessThan($hoy) || $dia->greaterThan($limite)) {
                continue;
            }

            $tieneHoras = $this->obtenerFranjasParaCualquierProfesional($profesionales, $seleccion, $dia)->isNotEmpty();

            if ($tieneHoras) {
                $dias[] = $dia->toDateString();
            }
        }

        return $dias;
    }

    private function seleccionDesde(Servicio|SeleccionServicios $servicio): SeleccionServicios
    {
        return $servicio instanceof SeleccionServicios ? $servicio : SeleccionServicios::deUno($servicio);
    }
}
