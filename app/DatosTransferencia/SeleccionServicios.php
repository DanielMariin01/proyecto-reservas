<?php

declare(strict_types=1);

namespace App\DatosTransferencia;

use App\Models\Negocio;
use App\Models\Profesional;
use App\Models\Servicio;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Uno o más Servicio elegidos para una sola cita (sección 4.3/15.1: el
 * cliente puede combinar varios al reservar). Sustituye a Servicio en toda
 * la cadena de disponibilidad (sección 5) para que un servicio solo sea,
 * sin casos especiales, una selección de uno — nunca hay dos caminos
 * distintos en el algoritmo.
 */
final readonly class SeleccionServicios
{
    /**
     * @param  Collection<int, Servicio>  $servicios  En el orden en que se eligieron.
     */
    private function __construct(
        public Collection $servicios,
    ) {}

    /**
     * @param  iterable<Servicio>  $servicios
     */
    public static function desde(iterable $servicios): self
    {
        $coleccion = collect($servicios)->values();

        if ($coleccion->isEmpty()) {
            throw new InvalidArgumentException('Una reserva necesita al menos un servicio.');
        }

        return new self($coleccion);
    }

    public static function deUno(Servicio $servicio): self
    {
        return new self(collect([$servicio]));
    }

    /**
     * Resuelve y ordena una lista de ids de servicio del negocio, sin
     * filtrar por visibilidad (para el panel, que puede agendar un
     * servicio oculto). Lanza 404 si algún id no existe en el negocio.
     *
     * @param  list<int>  $idsOrdenados
     */
    public static function paraNegocio(Negocio $negocio, array $idsOrdenados): self
    {
        return self::resolverOrdenados(Servicio::query()->where('negocio_id', $negocio->id), $idsOrdenados);
    }

    /**
     * Igual que paraNegocio(), pero solo entre los servicios visibles (para
     * la reserva pública, sección 15.1: la página pública nunca decide, solo
     * consume lo que el negocio ya marcó visible).
     *
     * @param  list<int>  $idsOrdenados
     */
    public static function paraNegocioVisible(Negocio $negocio, array $idsOrdenados): self
    {
        return self::resolverOrdenados(Servicio::query()->where('negocio_id', $negocio->id)->where('visible', true), $idsOrdenados);
    }

    /**
     * @param  Builder<Servicio>  $consulta
     * @param  list<int>  $idsOrdenados
     */
    private static function resolverOrdenados(Builder $consulta, array $idsOrdenados): self
    {
        $serviciosPorId = $consulta->whereIn('id', $idsOrdenados)->get()->keyBy('id');

        $ordenados = collect($idsOrdenados)->map(function (int $id) use ($serviciosPorId): Servicio {
            $servicio = $serviciosPorId->get($id);

            if ($servicio === null) {
                throw (new ModelNotFoundException)->setModel(Servicio::class, [$id]);
            }

            return $servicio;
        });

        return self::desde($ordenados);
    }

    public function primero(): Servicio
    {
        return $this->servicios->first() ?? throw new InvalidArgumentException('Una reserva necesita al menos un servicio.');
    }

    public function ultimo(): Servicio
    {
        return $this->servicios->last() ?? throw new InvalidArgumentException('Una reserva necesita al menos un servicio.');
    }

    /**
     * Los servicios adicionales al primero, en el orden en que se eligieron
     * (sección 4.3: el primero marca el margen de antes, estos completan la
     * lista que recibe DatosReserva::$serviciosAdicionales).
     *
     * @return list<Servicio>
     */
    public function resto(): array
    {
        return array_values($this->servicios->slice(1)->all());
    }

    public function negocioId(): int
    {
        return $this->primero()->negocio_id;
    }

    public function duracionMinutos(): int
    {
        return (int) $this->servicios->sum('duracion_minutos');
    }

    /**
     * Sección 5, paso 6: el margen antes se aplica una sola vez, al
     * principio de toda la cita (el del primer servicio elegido).
     */
    public function margenAntesMinutos(): int
    {
        return $this->primero()->margenAntesMinutos();
    }

    /**
     * El margen después (tiempo de limpieza) es el del último servicio.
     */
    public function margenDespuesMinutos(): int
    {
        return $this->ultimo()->margenDespuesMinutos();
    }

    /**
     * El más estricto (el mayor) de los avisos mínimos elegidos: la cita
     * completa no se ofrece antes de lo que exige el más exigente de sus
     * servicios.
     */
    public function avisoMinimoMinutos(): int
    {
        return (int) $this->servicios->max(fn (Servicio $servicio): int => $servicio->avisoMinimoMinutos());
    }

    public function precioTotalPara(Profesional $profesional): int
    {
        return (int) $this->servicios->sum(fn (Servicio $servicio): int => $profesional->precioParaServicio($servicio));
    }

    /**
     * @return list<int>
     */
    public function ids(): array
    {
        return array_values($this->servicios->map(fn (Servicio $servicio): int => $servicio->id)->all());
    }

    public function nombres(): string
    {
        return $this->servicios->pluck('nombre')->implode(' + ');
    }

    /**
     * Sección 5, paso 8: con "cualquier profesional", los candidatos son
     * quienes prestan TODOS los servicios elegidos, no solo uno.
     *
     * @return Collection<int, Profesional>
     */
    public function profesionalesActivosQueOfrecenTodo(): Collection
    {
        $candidatos = collect($this->primero()->profesionales()->where('activo', true)->get());

        foreach ($this->resto() as $servicio) {
            $idsDelServicio = collect($servicio->profesionales()->where('activo', true)->get())->pluck('id');
            $candidatos = $candidatos->whereIn('id', $idsDelServicio);
        }

        return $candidatos->values();
    }
}
