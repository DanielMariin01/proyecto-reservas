<?php

declare(strict_types=1);

namespace App\Services;

use App\DatosTransferencia\SeleccionServicios;
use App\Enums\EstadoCitaValor;
use App\Enums\OrigenCita;
use App\Estados\Cita\FabricaEstadoCita;
use App\Exceptions\ClienteYaTieneCitaException;
use App\Exceptions\HoraYaTomadaException;
use App\Models\Cita;
use App\Models\Cliente;
use App\Models\Negocio;
use App\Models\Profesional;
use App\Models\Servicio;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Mecanismo de concurrencia (sección 5, "bloqueo optimista al confirmar";
 * sección 10, "validación en transacción con bloqueo de fila del
 * profesional"): dentro de una transacción se bloquea la fila del
 * profesional con SELECT ... FOR UPDATE, lo que serializa cualquier otra
 * transacción que intente lo mismo para ese profesional hasta que esta
 * termine. Con la fila ya bloqueada se repite la verificación de choque;
 * si al despertar la segunda transacción ya existe una cita en esa franja,
 * falla y nunca llega a crear una fila duplicada. El candado es sobre la
 * fila del profesional, no sobre un rango de tiempo, por eso funciona sin
 * restricción de exclusión (MariaDB no la tiene).
 */
final class ServicioReservas
{
    public function __construct(
        private readonly FabricaEstadoCita $fabricaEstadoCita,
    ) {}

    public function reservar(
        Profesional $profesional,
        Servicio|SeleccionServicios $servicio,
        Cliente $cliente,
        CarbonImmutable $inicio,
        OrigenCita $origen,
        ?string $notas = null,
        bool $forzar = false,
    ): Cita {
        $seleccion = $servicio instanceof SeleccionServicios ? $servicio : SeleccionServicios::deUno($servicio);
        $fin = $inicio->addMinutes($seleccion->duracionMinutos());

        return DB::transaction(function () use ($profesional, $seleccion, $cliente, $inicio, $fin, $origen, $notas, $forzar): Cita {
            Profesional::query()->whereKey($profesional->id)->lockForUpdate()->first();

            if (! $forzar && $this->estaOcupado($profesional, $inicio, $fin)) {
                throw new HoraYaTomadaException;
            }

            if (! $forzar && $this->clienteYaTieneCita($cliente->id, $inicio, $fin)) {
                throw new ClienteYaTieneCitaException;
            }

            $negocio = Negocio::findOrFail($profesional->negocio_id);

            $cita = Cita::create([
                'negocio_id' => $profesional->negocio_id,
                'profesional_id' => $profesional->id,
                'servicio_id' => $seleccion->primero()->id,
                'cliente_id' => $cliente->id,
                'inicio' => $inicio,
                'fin' => $fin,
                'estado' => $negocio->confirmacion_manual ? EstadoCitaValor::Pendiente : EstadoCitaValor::Confirmada,
                'precio' => $seleccion->precioTotalPara($profesional),
                'origen' => $origen,
                'notas' => $notas,
                'token_cancelacion' => Str::random(40),
            ]);

            $this->guardarServiciosDeCita($cita, $profesional, $seleccion);

            return $cita;
        });
    }

    /**
     * Misma garantía de concurrencia que reservar(), pero sobre una cita
     * que ya existe: se usa desde ReprogramarCita. La propia cita se
     * excluye de la verificación de choque porque va a dejar su franja
     * vieja para ocupar la nueva.
     */
    /**
     * $nuevoProfesional es opcional (sección 4.3: el cliente también puede
     * cambiar de profesional al reprogramar, no solo de hora): sin él, se
     * bloquea y se valida el choque contra el profesional que la cita ya
     * tenía, igual que antes.
     */
    public function moverA(Cita $cita, CarbonImmutable $nuevoInicio, int $duracionMinutos, bool $forzar = false, ?Profesional $nuevoProfesional = null): Cita
    {
        $nuevoFin = $nuevoInicio->addMinutes($duracionMinutos);
        $profesionalId = $nuevoProfesional->id ?? $cita->profesional_id;

        return DB::transaction(function () use ($cita, $nuevoInicio, $nuevoFin, $forzar, $profesionalId): Cita {
            Profesional::query()->whereKey($profesionalId)->lockForUpdate()->first();

            $profesional = Profesional::findOrFail($profesionalId);

            if (! $forzar && $this->estaOcupado($profesional, $nuevoInicio, $nuevoFin, excluirCitaId: $cita->id)) {
                throw new HoraYaTomadaException;
            }

            if (! $forzar && $this->clienteYaTieneCita($cita->cliente_id, $nuevoInicio, $nuevoFin, excluirCitaId: $cita->id)) {
                throw new ClienteYaTieneCitaException;
            }

            $cita->update([
                'profesional_id' => $profesionalId,
                'inicio' => $nuevoInicio,
                'fin' => $nuevoFin,
            ]);

            return $cita;
        });
    }

    /**
     * Reemplaza los servicios de una cita que ya existe (sección 4.3: el
     * cliente puede cambiar qué servicio reservó) por una nueva selección,
     * con el precio y la duración recalculados para el profesional dado.
     * Se usa desde ReprogramarCita, después de moverA().
     */
    public function actualizarServiciosDeCita(Cita $cita, Profesional $profesional, SeleccionServicios $seleccion): void
    {
        $cita->servicios()->detach();
        $this->guardarServiciosDeCita($cita, $profesional, $seleccion);

        $cita->update([
            'servicio_id' => $seleccion->primero()->id,
            'precio' => $seleccion->precioTotalPara($profesional),
        ]);
    }

    /**
     * Una fila en cita_servicios por cada servicio elegido, en el orden en
     * que se eligieron, con el precio y la duración ya resueltos para el
     * profesional asignado (nunca recalculados después).
     */
    private function guardarServiciosDeCita(Cita $cita, Profesional $profesional, SeleccionServicios $seleccion): void
    {
        foreach ($seleccion->servicios->values() as $orden => $servicio) {
            $cita->servicios()->attach($servicio->id, [
                'precio' => $profesional->precioParaServicio($servicio),
                'duracion_minutos' => $servicio->duracion_minutos,
                'orden' => $orden,
            ]);
        }
    }

    private function estaOcupado(Profesional $profesional, CarbonImmutable $inicio, CarbonImmutable $fin, ?int $excluirCitaId = null): bool
    {
        return $this->existeCitaTraslapada('profesional_id', $profesional->id, $inicio, $fin, $excluirCitaId);
    }

    /**
     * Sección 5: el mismo cliente no puede quedar con dos citas que se
     * traslapen, sin importar si el profesional es el mismo o no — mismo
     * mecanismo de verificación que estaOcupado(), solo que por cliente_id
     * en vez de profesional_id.
     */
    private function clienteYaTieneCita(int $clienteId, CarbonImmutable $inicio, CarbonImmutable $fin, ?int $excluirCitaId = null): bool
    {
        return $this->existeCitaTraslapada('cliente_id', $clienteId, $inicio, $fin, $excluirCitaId);
    }

    private function existeCitaTraslapada(string $columna, int $valor, CarbonImmutable $inicio, CarbonImmutable $fin, ?int $excluirCitaId): bool
    {
        $estadosActivos = array_map(
            fn (EstadoCitaValor $estado): string => $estado->value,
            $this->fabricaEstadoCita->valoresActivos(),
        );

        return Cita::query()
            ->where($columna, $valor)
            ->whereIn('estado', $estadosActivos)
            ->where('inicio', '<', $fin)
            ->where('fin', '>', $inicio)
            ->when($excluirCitaId !== null, fn ($query) => $query->whereKeyNot($excluirCitaId))
            ->exists();
    }
}
