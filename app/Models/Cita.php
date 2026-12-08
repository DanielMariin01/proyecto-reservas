<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EstadoCitaValor;
use App\Enums\OrigenCita;
use App\Estados\Cita\EstadoCita;
use App\Estados\Cita\FabricaEstadoCita;
use App\Models\Concerns\PerteneceANegocio;
use Database\Factories\CitaFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

final class Cita extends Model
{
    /** @use HasFactory<CitaFactory> */
    use HasFactory;

    use PerteneceANegocio;

    protected $table = 'citas';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'negocio_id',
        'profesional_id',
        'servicio_id',
        'cliente_id',
        'inicio',
        'fin',
        'estado',
        'precio',
        'origen',
        'notas',
        'motivo_cancelacion',
        'token_cancelacion',
        'veces_reprogramada',
        'recordatorio_enviado_en',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'inicio' => 'immutable_datetime',
            'fin' => 'immutable_datetime',
            'estado' => EstadoCitaValor::class,
            'origen' => OrigenCita::class,
            'recordatorio_enviado_en' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Profesional, $this>
     */
    public function profesional(): BelongsTo
    {
        return $this->belongsTo(Profesional::class);
    }

    /**
     * @return BelongsTo<Servicio, $this>
     */
    public function servicio(): BelongsTo
    {
        return $this->belongsTo(Servicio::class);
    }

    /**
     * Sección 4.3/15.1: una cita puede combinar varios servicios; servicio_id
     * sigue apuntando al primero elegido (para lo que todavía lee ese dato
     * suelto), pero esta es la lista completa, en el orden en que se
     * eligieron.
     *
     * @return BelongsToMany<Servicio, $this, CitaServicio>
     */
    public function servicios(): BelongsToMany
    {
        return $this->belongsToMany(Servicio::class, 'cita_servicios')
            ->using(CitaServicio::class)
            ->withPivot(['precio', 'duracion_minutos', 'orden'])
            ->withTimestamps()
            ->orderBy('cita_servicios.orden');
    }

    public function nombresServicios(): string
    {
        return $this->servicios->pluck('nombre')->implode(' + ');
    }

    /**
     * @return BelongsTo<Cliente, $this>
     */
    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    /**
     * @return HasMany<Pago, $this>
     */
    public function pagos(): HasMany
    {
        return $this->hasMany(Pago::class);
    }

    /**
     * @return HasOne<Resena, $this>
     */
    public function resena(): HasOne
    {
        return $this->hasOne(Resena::class);
    }

    /**
     * Sección 4.8 (RF-PAG-01): si el pago se anula y se registra uno nuevo,
     * solo el más reciente sin anular cuenta como el pago vigente.
     */
    public function pagoActivo(): ?Pago
    {
        return $this->pagos()->whereNull('anulado_en')->latest()->first();
    }

    public function obtenerEstado(): EstadoCita
    {
        return app(FabricaEstadoCita::class)->paraValor($this->estado);
    }

    public function estaActiva(): bool
    {
        return $this->obtenerEstado()->estaActiva();
    }
}
