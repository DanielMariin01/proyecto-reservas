<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\EstadoCitaValor;
use App\Enums\OrigenCita;
use App\Models\Cita;
use App\Models\Cliente;
use App\Models\Negocio;
use App\Models\Profesional;
use App\Models\Servicio;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Cita>
 */
final class CitaFactory extends Factory
{
    protected $model = Cita::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $inicio = now()->addDay()->setTime(10, 0);

        return [
            'negocio_id' => Negocio::factory(),
            'profesional_id' => Profesional::factory(),
            'servicio_id' => Servicio::factory(),
            'cliente_id' => Cliente::factory(),
            'inicio' => $inicio,
            'fin' => $inicio->copy()->addMinutes(45),
            'estado' => EstadoCitaValor::Confirmada,
            'precio' => 20000,
            'origen' => OrigenCita::Panel,
        ];
    }

    public function pendiente(): static
    {
        return $this->state(fn (array $atributos): array => ['estado' => EstadoCitaValor::Pendiente]);
    }

    public function cancelada(): static
    {
        return $this->state(fn (array $atributos): array => ['estado' => EstadoCitaValor::Cancelada]);
    }

    /**
     * Toda cita de prueba gana su fila en cita_servicios a partir de su
     * propio servicio_id/precio, igual que la migración backfillea las
     * citas reales: así el motor de disponibilidad (que ya lee
     * cita_servicios, no servicio_id) funciona sin que cada prueba tenga
     * que armar la selección a mano. La duración sale del propio Servicio
     * (no de inicio/fin): muchas pruebas sobrescriben solo 'inicio' para
     * fechar la cita en el pasado o el futuro, sin tocar 'fin', así que
     * restar esas dos columnas aquí daría una duración irreal.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (Cita $cita): void {
            if ($cita->servicios()->exists()) {
                return;
            }

            $cita->servicios()->attach($cita->servicio_id, [
                'precio' => $cita->precio,
                'duracion_minutos' => Servicio::query()->findOrFail($cita->servicio_id)->duracion_minutos,
                'orden' => 0,
            ]);
        });
    }
}
