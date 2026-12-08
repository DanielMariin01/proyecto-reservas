<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cita_servicios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cita_id')->constrained('citas')->cascadeOnDelete();
            $table->foreignId('servicio_id')->constrained('servicios');
            $table->unsignedInteger('precio');
            $table->unsignedSmallInteger('duracion_minutos');
            $table->unsignedTinyInteger('orden')->default(0);
            $table->timestamps();

            $table->unique(['cita_id', 'servicio_id']);
        });

        $this->migrarCitasExistentes();
    }

    public function down(): void
    {
        Schema::dropIfExists('cita_servicios');
    }

    /**
     * Toda cita ya creada tenía un solo servicio_id: se vuelve su única
     * fila en cita_servicios, con el precio y la duración que ya tenía
     * guardados la cita (nunca recalculados), para que el resto del
     * sistema (que ahora lee cita_servicios como fuente de verdad) siga
     * viendo exactamente la misma cita.
     */
    private function migrarCitasExistentes(): void
    {
        DB::table('citas')->orderBy('id')->chunkById(500, function ($citas): void {
            $filas = $citas->map(fn ($cita): array => [
                'cita_id' => $cita->id,
                'servicio_id' => $cita->servicio_id,
                'precio' => $cita->precio,
                'duracion_minutos' => (int) round((strtotime($cita->fin) - strtotime($cita->inicio)) / 60),
                'orden' => 0,
                'created_at' => $cita->created_at,
                'updated_at' => $cita->updated_at,
            ])->all();

            if ($filas !== []) {
                DB::table('cita_servicios')->insert($filas);
            }
        });
    }
};
