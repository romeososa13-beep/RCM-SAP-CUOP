<?php

namespace App\Models;

use App\Exceptions\CobranzaException;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;

class CorteCaja extends Model
{
    protected $table = 'cortes_caja';

    protected $fillable = ['user_id', 'fecha', 'num_pagos', 'total', 'por_forma', 'cerrado_at', 'cerrado_por',
        'reabierto_at', 'reabierto_por', 'motivo_reapertura'];

    protected function casts(): array
    {
        return ['fecha' => 'date', 'total' => 'decimal:2', 'por_forma' => 'array',
            'cerrado_at' => 'datetime', 'reabierto_at' => 'datetime'];
    }

    public function cajero(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function cerradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cerrado_por');
    }

    public function reabiertoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reabierto_por');
    }

    public function getEstaCerradoAttribute(): bool
    {
        return $this->reabierto_at === null;
    }

    /** ¿El corte de ese cajero en ese día está cerrado? */
    public static function cerrado(int $cajeroId, CarbonInterface|string $fecha): bool
    {
        $dia = $fecha instanceof CarbonInterface ? $fecha->toDateString() : substr($fecha, 0, 10);

        return static::where('user_id', $cajeroId)->whereDate('fecha', $dia)->whereNull('reabierto_at')->exists();
    }

    /**
     * Serializa cobros, cancelaciones y el cierre del corte de un cajero en un día:
     * así ningún pago queda fuera de los totales de un corte que se cierra al mismo tiempo.
     */
    public static function conCandado(int $cajeroId, CarbonInterface|string $fecha, Closure $callback): mixed
    {
        $dia = $fecha instanceof CarbonInterface ? $fecha->toDateString() : substr($fecha, 0, 10);

        try {
            return Cache::lock("corte-caja:{$cajeroId}:{$dia}", 60)->block(15, $callback);
        } catch (LockTimeoutException) {
            throw new CobranzaException('El corte de caja de ese día se está procesando. Intente de nuevo en unos segundos.');
        }
    }
}
