<?php

/*
 * Archivo: app/Domain/Ventas/Services/CajaService.php
 *
 * Servicio de la caja del día, separada por línea.
 * Qué hace: abrir() (una abierta a la vez, una por día); asegurarDeHoy() abre
 * sola la caja con la primera venta y cierra sola, sin diferencias, la que
 * quedó abierta de otro día; resumen() calcula lo esperado por línea (inicial
 * + ventas confirmadas + cambios cobrados); cerrar() guarda la fotografía.
 * Lo usa: la pantalla de venta (cobrar, cambio de talla, vendido hoy).
 */

namespace App\Domain\Ventas\Services;

use App\Domain\Catalogo\Models\Responsable;
use App\Domain\Ventas\Enums\EstadoCaja;
use App\Domain\Ventas\Enums\EstadoVenta;
use App\Domain\Ventas\Enums\TipoLineaVenta;
use App\Domain\Ventas\Models\Caja;
use App\Domain\Ventas\Models\CajaLinea;
use App\Domain\Ventas\Models\CambioTalla;
use App\Domain\Ventas\Models\VentaLinea;
use App\Models\User;
use App\Support\AlcanceResponsable;
use App\Support\Centavos;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Una caja por día, con una fila por línea de negocio: RM y GL guardan su
 * efectivo por separado, y el cierre dice cuánto debería haber en cada una.
 */
class CajaService
{
    /**
     * @param  array<int, string|float|int>  $montosIniciales  responsable_id => monto con que abre cada caja
     */
    public function abrir(User $user, array $montosIniciales = [], ?CarbonInterface $fecha = null, ?string $nota = null): Caja
    {
        $fecha ??= Carbon::today();

        $pendiente = Caja::query()->where('estado', EstadoCaja::ABIERTA)->first();
        if ($pendiente) {
            throw new InvalidArgumentException("La caja del {$pendiente->fecha->format('d/m/Y')} sigue abierta: ciérrala antes de abrir otra.");
        }

        if (Caja::query()->whereDate('fecha', $fecha)->exists()) {
            throw new InvalidArgumentException("La caja del {$fecha->format('d/m/Y')} ya fue abierta y cerrada.");
        }

        return DB::transaction(function () use ($user, $montosIniciales, $fecha, $nota) {
            $caja = Caja::query()->create([
                'fecha' => $fecha,
                'estado' => EstadoCaja::ABIERTA,
                'abierta_por' => $user->id,
                'abierta_en' => now(),
                'nota' => $nota,
            ]);

            foreach (Responsable::query()->where('activo', true)->orderBy('codigo')->get() as $responsable) {
                $caja->lineas()->create([
                    'responsable_id' => $responsable->id,
                    'monto_inicial' => Centavos::aDecimal(Centavos::desde($montosIniciales[$responsable->id] ?? 0)),
                ]);
            }

            return $caja->load('lineas');
        });
    }

    public function abiertaDeHoy(): ?Caja
    {
        return Caja::query()
            ->where('estado', EstadoCaja::ABIERTA)
            ->whereDate('fecha', Carbon::today())
            ->first();
    }

    /**
     * Mientras la familia no lleve el cierre de caja, la caja trabaja sola:
     * la primera venta del día la abre en cero, y si quedó abierta la de un
     * día anterior, la cierra contando exactamente lo esperado. Así las
     * ventas siguen agrupadas por día y por línea sin que nadie la vea.
     */
    public function asegurarDeHoy(User $user): Caja
    {
        if ($abierta = $this->abiertaDeHoy()) {
            return $abierta;
        }

        return DB::transaction(function () use ($user) {
            $anterior = Caja::query()->where('estado', EstadoCaja::ABIERTA)->lockForUpdate()->first();

            if ($anterior) {
                $esperados = $this->resumen($anterior)->pluck('esperado', 'responsable_id')->all();
                $this->cerrar($anterior, $esperados, $user, 'Cierre automático');
            }

            return $this->abiertaDeHoy() ?? $this->abrir($user);
        });
    }

    public function exigirAbiertaDeHoy(): Caja
    {
        return $this->abiertaDeHoy()
            ?? throw new InvalidArgumentException('No hay caja abierta hoy: ábrela antes de registrar ventas o cambios.');
    }

    /**
     * Cuánto debería haber en cada caja: lo que abrió + lo vendido por esa
     * línea (ventas confirmadas) + lo cobrado en cambios de talla.
     *
     * @return Collection<int, array{responsable_id: int, responsable: string, monto_inicial: string, ventas: string, cambios: string, vendido: string, esperado: string}>
     */
    public function resumen(Caja $caja): Collection
    {
        return AlcanceResponsable::ignorar(function () use ($caja) {
            $ventas = VentaLinea::query()
                ->join('ventas', 'ventas.id', '=', 'venta_lineas.venta_id')
                ->where('ventas.caja_id', $caja->id)
                ->where('ventas.estado', EstadoVenta::CONFIRMADA)
                ->whereIn('venta_lineas.tipo', [TipoLineaVenta::PIEZA, TipoLineaVenta::COMPONENTE])
                ->groupBy('venta_lineas.responsable_id')
                ->selectRaw('venta_lineas.responsable_id, SUM(venta_lineas.total) AS monto')
                ->pluck('monto', 'responsable_id');

            $cambios = CambioTalla::query()
                ->where('caja_id', $caja->id)
                ->groupBy('responsable_id')
                ->selectRaw('responsable_id, SUM(diferencia_cobrada) AS monto')
                ->pluck('monto', 'responsable_id');

            return $caja->lineas()->with('responsable')->get()->map(function (CajaLinea $linea) use ($ventas, $cambios) {
                $vendidoVentas = Centavos::desde($ventas[$linea->responsable_id] ?? 0);
                $vendidoCambios = Centavos::desde($cambios[$linea->responsable_id] ?? 0);
                $vendido = $vendidoVentas + $vendidoCambios;

                return [
                    'responsable_id' => $linea->responsable_id,
                    'responsable' => $linea->responsable->codigo,
                    'monto_inicial' => Centavos::aDecimal(Centavos::desde($linea->monto_inicial)),
                    'ventas' => Centavos::aDecimal($vendidoVentas),
                    'cambios' => Centavos::aDecimal($vendidoCambios),
                    'vendido' => Centavos::aDecimal($vendido),
                    'esperado' => Centavos::aDecimal(Centavos::desde($linea->monto_inicial) + $vendido),
                ];
            });
        });
    }

    /**
     * Cierra la caja guardando la fotografía por línea: vendido, esperado,
     * contado y diferencia (contado − esperado; negativo = falta dinero).
     *
     * @param  array<int, string|float|int>  $contados  responsable_id => efectivo contado
     */
    public function cerrar(Caja $caja, array $contados, User $user, ?string $nota = null): Caja
    {
        if (! $caja->estaAbierta()) {
            throw new InvalidArgumentException('Esta caja ya está cerrada.');
        }

        $resumen = $this->resumen($caja)->keyBy('responsable_id');

        $faltantes = $resumen->keys()->diff(array_keys($contados));
        if ($faltantes->isNotEmpty()) {
            throw new InvalidArgumentException('Falta el monto contado de alguna de las cajas.');
        }

        return DB::transaction(function () use ($caja, $contados, $user, $nota, $resumen) {
            foreach ($caja->lineas as $linea) {
                $fila = $resumen[$linea->responsable_id];
                $contado = Centavos::desde($contados[$linea->responsable_id]);

                $linea->update([
                    'vendido' => $fila['vendido'],
                    'esperado' => $fila['esperado'],
                    'contado' => Centavos::aDecimal($contado),
                    'diferencia' => Centavos::aDecimal($contado - Centavos::desde($fila['esperado'])),
                ]);
            }

            $caja->update([
                'estado' => EstadoCaja::CERRADA,
                'cerrada_por' => $user->id,
                'cerrada_en' => now(),
                'nota' => $nota ?? $caja->nota,
            ]);

            return $caja->load('lineas');
        });
    }
}
