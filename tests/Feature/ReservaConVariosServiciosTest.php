<?php

declare(strict_types=1);

use App\Actions\CrearProfesional;
use App\DatosTransferencia\DatosNuevoProfesional;
use App\Enums\DiaSemana;
use App\Models\Cita;
use App\Models\HorarioTrabajo;
use App\Models\Negocio;
use App\Models\Profesional;
use App\Models\Servicio;
use Carbon\CarbonImmutable;

/**
 * Negocio con un profesional ("Japo") activo con horario todos los martes
 * 10:00-13:00 (hora Bogotá) y dos servicios visibles: Corte (60 min,
 * $20.000) y Barba (30 min, $10.000), ambos atendidos por Japo.
 *
 * @return array{negocio: Negocio, japo: Profesional, corte: Servicio, barba: Servicio, fecha: CarbonImmutable}
 */
function negocioConDosServiciosParaJapo(): array
{
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-01 00:00:00', 'America/Bogota'));

    $negocio = Negocio::factory()->create(['zona_horaria' => 'America/Bogota']);
    $japo = app(CrearProfesional::class)->ejecutar(new DatosNuevoProfesional(negocio: $negocio, nombre: 'Japo'));

    $corte = Servicio::factory()->create([
        'negocio_id' => $negocio->id,
        'nombre' => 'Corte',
        'duracion_minutos' => 60,
        'precio' => 20000,
        'intervalo_franjas_minutos' => 30,
        'visible' => true,
    ]);
    $barba = Servicio::factory()->create([
        'negocio_id' => $negocio->id,
        'nombre' => 'Barba',
        'duracion_minutos' => 30,
        'precio' => 10000,
        'intervalo_franjas_minutos' => 30,
        'visible' => true,
    ]);
    $corte->profesionales()->attach($japo->id);
    $barba->profesionales()->attach($japo->id);

    $fecha = CarbonImmutable::now('America/Bogota')->next(CarbonImmutable::TUESDAY);

    HorarioTrabajo::factory()->create([
        'negocio_id' => $negocio->id,
        'profesional_id' => $japo->id,
        'dia_semana' => DiaSemana::from($fecha->dayOfWeek),
        'hora_inicio' => '10:00:00',
        'hora_fin' => '13:00:00',
    ]);

    return ['negocio' => $negocio, 'japo' => $japo, 'corte' => $corte, 'barba' => $barba, 'fecha' => $fecha];
}

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

test('POST reservas con varios servicios suma la duracion y el precio, y ocupa todo el bloque en la agenda', function (): void {
    ['negocio' => $negocio, 'japo' => $japo, 'corte' => $corte, 'barba' => $barba, 'fecha' => $fecha] = negocioConDosServiciosParaJapo();

    $respuesta = $this->postJson("/api/publico/{$negocio->slug}/reservas", [
        'servicios_ids' => [$corte->id, $barba->id],
        'profesional_id' => $japo->id,
        'inicio' => $fecha->copy()->setTime(10, 0)->utc()->toIso8601String(),
        'nombre' => 'Ana',
        'celular' => '3001234567',
        'autorizacion_datos' => true,
    ]);

    $respuesta->assertCreated();
    expect($respuesta->json('data.servicio'))->toBe('Corte + Barba');
    expect($respuesta->json('data.precio'))->toBe(30000);

    $cita = Cita::query()->where('profesional_id', $japo->id)->first();
    expect((int) $cita->inicio->diffInMinutes($cita->fin))->toBe(90);
    expect($cita->servicios()->count())->toBe(2);
    expect((int) $cita->servicios()->find($corte->id)->pivot->precio)->toBe(20000);
    expect((int) $cita->servicios()->find($barba->id)->pivot->precio)->toBe(10000);

    // El bloque de 90 min ocupa hasta las 11:30: una segunda cita a las
    // 11:00 (dentro de ese bloque) debe chocar, aunque solo pida Barba.
    $respuestaChoque = $this->postJson("/api/publico/{$negocio->slug}/reservas", [
        'servicios_ids' => [$barba->id],
        'profesional_id' => $japo->id,
        'inicio' => $fecha->copy()->setTime(11, 0)->utc()->toIso8601String(),
        'nombre' => 'Beto',
        'celular' => '3009876543',
        'autorizacion_datos' => true,
    ]);

    $respuestaChoque->assertStatus(409);

    // Pero una cita justo a las 11:30 (cuando termina el bloque) si cabe.
    $respuestaLibre = $this->postJson("/api/publico/{$negocio->slug}/reservas", [
        'servicios_ids' => [$barba->id],
        'profesional_id' => $japo->id,
        'inicio' => $fecha->copy()->setTime(11, 30)->utc()->toIso8601String(),
        'nombre' => 'Carla',
        'celular' => '3005551111',
        'autorizacion_datos' => true,
    ]);

    $respuestaLibre->assertCreated();
});

test('GET disponibilidad con varios servicios solo muestra franjas donde cabe la duracion combinada', function (): void {
    ['negocio' => $negocio, 'japo' => $japo, 'corte' => $corte, 'barba' => $barba, 'fecha' => $fecha] = negocioConDosServiciosParaJapo();

    $respuesta = $this->getJson(
        "/api/publico/{$negocio->slug}/disponibilidad?servicios[]={$corte->id}&servicios[]={$barba->id}&profesional={$japo->id}&fecha={$fecha->toDateString()}",
    );

    $respuesta->assertOk();
    $horas = collect($respuesta->json('data'))->pluck('horaVisible');

    // Horario 10:00-13:00, bloque de 90 min: la ultima hora posible es
    // 11:30 (termina justo a las 13:00). No puede haber una de 12:00.
    expect($horas->all())->toBe(['10:00 a. m.', '10:30 a. m.', '11:00 a. m.', '11:30 a. m.']);
});

test('con cualquier profesional, solo se asigna a quien ofrece TODOS los servicios elegidos', function (): void {
    ['negocio' => $negocio, 'japo' => $japo, 'corte' => $corte, 'barba' => $barba, 'fecha' => $fecha] = negocioConDosServiciosParaJapo();

    // Juanes solo ofrece Corte, no Barba: no deberia poder ser elegido
    // cuando el cliente pide los dos servicios juntos.
    $juanes = app(CrearProfesional::class)->ejecutar(new DatosNuevoProfesional(negocio: $negocio, nombre: 'Juanes'));
    $corte->profesionales()->attach($juanes->id);
    HorarioTrabajo::factory()->create([
        'negocio_id' => $negocio->id,
        'profesional_id' => $juanes->id,
        'dia_semana' => DiaSemana::from($fecha->dayOfWeek),
        'hora_inicio' => '10:00:00',
        'hora_fin' => '13:00:00',
    ]);

    $respuesta = $this->postJson("/api/publico/{$negocio->slug}/reservas", [
        'servicios_ids' => [$corte->id, $barba->id],
        'inicio' => $fecha->copy()->setTime(10, 0)->utc()->toIso8601String(),
        'nombre' => 'Ana',
        'celular' => '3001234567',
        'autorizacion_datos' => true,
    ]);

    $respuesta->assertCreated();
    expect(Cita::query()->where('profesional_id', $japo->id)->count())->toBe(1);
    expect(Cita::query()->where('profesional_id', $juanes->id)->count())->toBe(0);
});
