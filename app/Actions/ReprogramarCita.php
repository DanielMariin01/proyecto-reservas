<?php

declare(strict_types=1);

namespace App\Actions;

use App\DatosTransferencia\DatosReprogramacion;
use App\DatosTransferencia\SeleccionServicios;
use App\Disponibilidad\HoraDisponible;
use App\Enums\EstadoCitaValor;
use App\Enums\Permiso;
use App\Events\CitaReprogramada;
use App\Exceptions\FueraDePoliticaDeCancelacionException;
use App\Exceptions\HoraInvalidaException;
use App\Exceptions\MaximoDeReprogramacionesException;
use App\Exceptions\TransicionDeEstadoInvalidaException;
use App\Models\Cita;
use App\Models\Negocio;
use App\Models\Profesional;
use App\Models\Usuario;
use App\Services\ServicioDisponibilidad;
use App\Services\ServicioReservas;
use Carbon\CarbonImmutable;

final class ReprogramarCita
{
    public function __construct(
        private readonly ServicioReservas $servicioReservas,
        private readonly ServicioDisponibilidad $servicioDisponibilidad,
    ) {}

    public function ejecutar(DatosReprogramacion $datos): Cita
    {
        $cita = $datos->cita;
        $estado = $cita->obtenerEstado();

        if (! $estado->puedeTransicionarA(EstadoCitaValor::Reprogramada)) {
            throw new TransicionDeEstadoInvalidaException($estado->valor(), EstadoCitaValor::Reprogramada);
        }

        $negocio = Negocio::findOrFail($cita->negocio_id);

        if ($cita->veces_reprogramada >= $negocio->maximo_reprogramaciones) {
            throw new MaximoDeReprogramacionesException($negocio->maximo_reprogramaciones);
        }

        if ($this->debeRespetarPolitica($datos->reprogramadaPor)) {
            $this->validarVentana($cita, $negocio);
        }

        $profesional = $datos->nuevoProfesionalId !== null
            ? Profesional::query()->where('negocio_id', $negocio->id)->findOrFail($datos->nuevoProfesionalId)
            : Profesional::findOrFail($cita->profesional_id);

        $seleccion = $datos->nuevosServiciosIds !== null
            ? SeleccionServicios::paraNegocioVisible($negocio, $datos->nuevosServiciosIds)
            : SeleccionServicios::desde($cita->servicios);

        if (! $datos->forzar && ! $this->esFranjaValida($profesional, $seleccion, $datos->nuevoInicio, $negocio)) {
            throw new HoraInvalidaException;
        }

        $inicioAnterior = $cita->inicio;

        $cita = $this->servicioReservas->moverA($cita, $datos->nuevoInicio, $seleccion->duracionMinutos(), $datos->forzar, $profesional);

        if ($datos->nuevosServiciosIds !== null) {
            $this->servicioReservas->actualizarServiciosDeCita($cita, $profesional, $seleccion);
        }

        $cita->update([
            'estado' => EstadoCitaValor::Confirmada,
            'veces_reprogramada' => $cita->veces_reprogramada + 1,
        ]);

        CitaReprogramada::dispatch($cita, $inicioAnterior, $datos->reprogramadaPor);

        return $cita;
    }

    private function debeRespetarPolitica(?Usuario $reprogramadaPor): bool
    {
        if ($reprogramadaPor === null) {
            return true;
        }

        return ! $reprogramadaPor->can(Permiso::GestionarCitasTodas->value);
    }

    private function validarVentana(Cita $cita, Negocio $negocio): void
    {
        $limite = $cita->inicio->subHours($negocio->horas_minimas_reprogramacion);

        if (CarbonImmutable::now()->greaterThan($limite)) {
            throw new FueraDePoliticaDeCancelacionException($negocio->horas_minimas_reprogramacion);
        }
    }

    private function esFranjaValida(Profesional $profesional, SeleccionServicios $seleccion, CarbonImmutable $nuevoInicio, Negocio $negocio): bool
    {
        $fechaLocal = CarbonImmutable::parse(
            $nuevoInicio->setTimezone($negocio->zona_horaria)->toDateString(),
            $negocio->zona_horaria,
        );

        return $this->servicioDisponibilidad
            ->obtenerFranjasDisponibles($profesional, $seleccion, $fechaLocal)
            ->contains(fn (HoraDisponible $hora): bool => $hora->inicio->equalTo($nuevoInicio));
    }
}
