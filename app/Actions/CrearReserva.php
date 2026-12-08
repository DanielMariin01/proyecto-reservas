<?php

declare(strict_types=1);

namespace App\Actions;

use App\DatosTransferencia\DatosReserva;
use App\Disponibilidad\HoraDisponible;
use App\Enums\EstadoCitaValor;
use App\Estados\Cita\FabricaEstadoCita;
use App\Events\CitaCreada;
use App\Exceptions\HoraInvalidaException;
use App\Exceptions\HoraYaTomadaException;
use App\Models\Cita;
use App\Models\Profesional;
use App\Services\ServicioDisponibilidad;
use App\Services\ServicioReservas;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class CrearReserva
{
    public function __construct(
        private readonly ServicioReservas $servicioReservas,
        private readonly ServicioDisponibilidad $servicioDisponibilidad,
        private readonly FabricaEstadoCita $fabricaEstadoCita,
        private readonly ResolverOCrearCliente $resolverOCrearCliente,
    ) {}

    /**
     * El Cliente se resuelve/crea solo después de confirmar que la franja
     * sigue siendo válida, y dentro de la misma transacción que la
     * reserva en sí (ServicioReservas::reservar() ya abre una, Laravel
     * anida esta en esa misma conexión): así, si la hora resulta inválida
     * o -ya con la fila del profesional bloqueada- alguien más la tomó
     * primero, todo se revierte junto. Antes el Cliente se creaba de
     * primero, incondicionalmente, así que cualquier intento fallido
     * (hora pasada, horario ocupado, el profesional elegido sin cupo)
     * dejaba un Cliente huérfano sin ninguna Cita real.
     */
    public function ejecutar(DatosReserva $datos): Cita
    {
        $cita = DB::transaction(function () use ($datos): Cita {
            $profesional = $datos->profesional;

            if ($profesional === null) {
                $profesional = $this->elegirProfesional($datos);
            }

            if (! $datos->forzar && ! $this->esFranjaValida($profesional, $datos)) {
                throw new HoraInvalidaException;
            }

            $cliente = $this->resolverOCrearCliente->ejecutar(
                $datos->negocio,
                $datos->nombreCliente,
                $datos->celularCliente,
                $datos->correoCliente,
            );

            return $this->servicioReservas->reservar(
                profesional: $profesional,
                servicio: $datos->seleccion,
                cliente: $cliente,
                inicio: $datos->inicio,
                origen: $datos->origen,
                notas: $datos->notas,
                forzar: $datos->forzar,
            );
        });

        CitaCreada::dispatch($cita);

        return $cita;
    }

    /**
     * Sección 5, paso 8: entre los profesionales que prestan todos los
     * servicios elegidos y tienen la franja pedida libre, asigna al que
     * tenga menos citas ese día.
     */
    private function elegirProfesional(DatosReserva $datos): Profesional
    {
        $candidatos = $datos->seleccion->profesionalesActivosQueOfrecenTodo();

        $disponibles = $candidatos->filter(
            fn (Profesional $candidato): bool => $this->esFranjaValida($candidato, $datos),
        );

        $elegido = $disponibles->sortBy(
            fn (Profesional $candidato): int => $this->citasActivasEseDia($candidato, $datos),
        )->first();

        if ($elegido === null) {
            throw new HoraYaTomadaException;
        }

        return $elegido;
    }

    private function esFranjaValida(Profesional $profesional, DatosReserva $datos): bool
    {
        $fechaLocal = CarbonImmutable::parse(
            $datos->inicio->setTimezone($datos->negocio->zona_horaria)->toDateString(),
            $datos->negocio->zona_horaria,
        );

        return $this->servicioDisponibilidad
            ->obtenerFranjasDisponibles($profesional, $datos->seleccion, $fechaLocal)
            ->contains(fn (HoraDisponible $hora): bool => $hora->inicio->equalTo($datos->inicio));
    }

    private function citasActivasEseDia(Profesional $profesional, DatosReserva $datos): int
    {
        $fechaLocal = $datos->inicio->setTimezone($datos->negocio->zona_horaria)->startOfDay();
        $inicioDiaUtc = $fechaLocal->utc();
        $finDiaUtc = $fechaLocal->endOfDay()->utc();

        $estadosActivos = array_map(
            fn (EstadoCitaValor $estado): string => $estado->value,
            $this->fabricaEstadoCita->valoresActivos(),
        );

        return Cita::query()
            ->where('profesional_id', $profesional->id)
            ->whereIn('estado', $estadosActivos)
            ->where('inicio', '>=', $inicioDiaUtc)
            ->where('inicio', '<', $finDiaUtc)
            ->count();
    }
}
