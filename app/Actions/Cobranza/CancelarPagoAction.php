<?php

namespace App\Actions\Cobranza;

use App\Exceptions\CobranzaException;
use App\Models\Adeudo;
use App\Models\Bitacora;
use App\Models\CorteCaja;
use App\Models\Pago;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CancelarPagoAction
{
    /**
     * Cancela un pago (soft delete auditable) y reabre el adeudo si queda saldo.
     * El folio NO se reutiliza: queda en el historial como cancelado.
     */
    public function execute(int $pagoId, User $usuario, string $motivo): void
    {
        if (! $usuario->hasRole('Administrador')) {
            throw new CobranzaException('Solo un Administrador puede cancelar pagos.');
        }

        if (mb_strlen(trim($motivo)) < 5) {
            throw new CobranzaException('Indique el motivo de la cancelación (mínimo 5 caracteres).');
        }

        $original = Pago::query()->find($pagoId, ['id', 'user_id', 'fecha_pago'])
            ?? throw new CobranzaException('El pago no existe o ya fue cancelado.');

        CorteCaja::conCandado($original->user_id, $original->fecha_pago, fn () => DB::transaction(function () use ($pagoId, $usuario, $motivo) {
            $pago = Pago::query()->whereKey($pagoId)->lockForUpdate()->first();

            if (! $pago) {
                throw new CobranzaException('El pago no existe o ya fue cancelado.');
            }

            if (CorteCaja::cerrado($pago->user_id, $pago->fecha_pago)) {
                throw new CobranzaException("El pago {$pago->folio_pago} pertenece a un corte de caja cerrado. Reabra primero el corte de ese día.");
            }

            $adeudo = Adeudo::query()->whereKey($pago->adeudo_id)->lockForUpdate()->firstOrFail();
            $liquidadoATiempo = $this->liquidadoATiempo($adeudo);

            $pago->forceFill([
                'cancelado_por' => $usuario->getKey(),
                'motivo_cancelacion' => mb_strtoupper(trim($motivo)),
            ])->save();
            $pago->delete();

            $adeudo->load('pagos');
            $adeudo->forceFill([
                'pagado' => RegistrarPagoAction::aCentavos($adeudo->saldo_pendiente) <= 0,
            ])->save();

            if ($liquidadoATiempo && ! $adeudo->pagado) {
                $adeudo->forceFill(['exento_recargo' => true])->save();
                Bitacora::registrar('exento_recargo', 'adeudo', $adeudo->id,
                    "{$adeudo->matricula} · {$adeudo->concepto} · sin recargo: el pago cancelado {$pago->folio_pago} se hizo a tiempo");
            }
        }));
    }

    /**
     * El adeudo estaba liquidado sin recargo y con todos sus pagos dentro del plazo:
     * cancelar uno de ellos (p. ej. por error de captura) no debe generar recargo.
     */
    private function liquidadoATiempo(Adeudo $adeudo): bool
    {
        if (! $adeudo->pagado || $adeudo->exento_recargo || (float) $adeudo->recargo_aplicado > 0
            || ! in_array($adeudo->tipo->value, config('cobranza.tipos_con_recargo'), true)) {
            return false;
        }

        $limite = $adeudo->fecha_vencimiento->toDateString();

        return $adeudo->pagos()->get(['fecha_pago'])
            ->every(fn (Pago $p) => $p->fecha_pago->toDateString() <= $limite);
    }
}
