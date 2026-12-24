<?php

/*
 * Archivo: app/Domain/Inventario/Services/InventarioMaterialService.php
 *
 * Servicio del kardex de materiales.
 * Qué hace: registrar() (un solo inventario inicial por material), reversar()
 * (una sola vez, nunca un reverso), stock() a una fecha, kardex() con saldo
 * acumulado y alerta de stock negativo.
 * Lo usa: MaterialsTable y el importador de inventario de materiales.
 */

namespace App\Domain\Inventario\Services;

use App\Domain\Inventario\Enums\TipoMovimientoMaterial;
use App\Domain\Inventario\Models\MovimientoMaterial;
use App\Domain\Materiales\Models\Material;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use InvalidArgumentException;

class InventarioMaterialService
{
    public function registrar(
        Material $material,
        TipoMovimientoMaterial $tipo,
        float $cantidad,
        CarbonInterface $fechaHecho,
        User $user,
        ?Model $referencia = null,
        ?float $costoUnitario = null,
        ?string $ubicacion = null,
        string $origen = 'CAPTURA',
        ?string $nota = null,
    ): MovimientoMaterial {
        if ($tipo === TipoMovimientoMaterial::INVENTARIO_INICIAL && $this->tieneInventarioInicial($material)) {
            throw new InvalidArgumentException("El material {$material->codigo} ya tiene inventario inicial; corrige con un ajuste.");
        }

        return MovimientoMaterial::create([
            'material_id' => $material->id,
            'tipo' => $tipo,
            'cantidad' => $cantidad,
            'costo_unitario' => $costoUnitario,
            'fecha_hecho' => $fechaHecho,
            'referencia_type' => $referencia?->getMorphClass(),
            'referencia_id' => $referencia?->getKey(),
            'responsable_id' => $material->responsable_id,
            'ubicacion' => $ubicacion,
            'origen' => $origen,
            'user_id' => $user->id,
            'nota' => $nota,
        ]);
    }

    public function reversar(MovimientoMaterial $movimiento, User $user, ?string $nota = null): MovimientoMaterial
    {
        if ($movimiento->tipo === TipoMovimientoMaterial::REVERSO) {
            throw new InvalidArgumentException('No se puede reversar un movimiento que ya es un reverso.');
        }

        $yaReversado = MovimientoMaterial::query()
            ->where('movimiento_reversado_id', $movimiento->id)
            ->exists();

        if ($yaReversado) {
            throw new InvalidArgumentException('Este movimiento ya fue reversado anteriormente.');
        }

        return MovimientoMaterial::create([
            'material_id' => $movimiento->material_id,
            'tipo' => TipoMovimientoMaterial::REVERSO,
            'cantidad' => -1 * (float) $movimiento->cantidad,
            'costo_unitario' => $movimiento->costo_unitario,
            'fecha_hecho' => now(),
            'referencia_type' => $movimiento->referencia_type,
            'referencia_id' => $movimiento->referencia_id,
            'responsable_id' => $movimiento->responsable_id,
            'ubicacion' => $movimiento->ubicacion,
            'origen' => $movimiento->origen,
            'user_id' => $user->id,
            'nota' => $nota,
            'movimiento_reversado_id' => $movimiento->id,
        ]);
    }

    public function stock(Material $material, ?CarbonInterface $fecha = null): float
    {
        return (float) MovimientoMaterial::query()
            ->where('material_id', $material->id)
            ->when($fecha, fn ($query) => $query->whereDate('fecha_hecho', '<=', $fecha))
            ->sum('cantidad');
    }

    /**
     * Kardex ordenado cronológicamente con saldo acumulado.
     *
     * @return Collection<int, MovimientoMaterial>
     */
    public function kardex(Material $material, ?CarbonInterface $desde = null, ?CarbonInterface $hasta = null): Collection
    {
        $movimientos = MovimientoMaterial::query()
            ->where('material_id', $material->id)
            ->when($desde, fn ($query) => $query->whereDate('fecha_hecho', '>=', $desde))
            ->when($hasta, fn ($query) => $query->whereDate('fecha_hecho', '<=', $hasta))
            ->orderBy('fecha_hecho')
            ->orderBy('id')
            ->get();

        $saldo = $desde ? $this->stock($material, $desde->copy()->subDay()) : 0.0;

        return $movimientos->map(function (MovimientoMaterial $movimiento) use (&$saldo) {
            $saldo += (float) $movimiento->cantidad;
            $movimiento->setAttribute('saldo', $saldo);

            return $movimiento;
        });
    }

    /**
     * "Conteo inicial" de un material (REV-02): deja el stock IGUAL a lo
     * contado, igual que InventarioService::registrarConteoInicial().
     */
    public function registrarConteoInicial(Material $material, float $contado, User $user, CarbonInterface $fecha, ?string $ubicacion = null, ?string $nota = null): MovimientoMaterial
    {
        if ($contado < 0) {
            throw new InvalidArgumentException('Lo contado debe ser cero o más.');
        }

        $previo = $this->stock($material);
        $diferencia = $contado - $previo;
        $tipo = $diferencia >= 0 ? TipoMovimientoMaterial::INVENTARIO_INICIAL : TipoMovimientoMaterial::AJUSTE;
        $detalle = $previo != 0 ? "Contado {$contado}; el sistema ya tenía {$previo}" : null;

        return $this->registrar($material, $tipo, $diferencia, $fecha, $user,
            ubicacion: $ubicacion,
            nota: collect([$nota, $detalle])->filter()->join('. ') ?: null,
        );
    }

    public function tieneStockNegativo(Material $material): bool
    {
        return $this->stock($material) < 0;
    }

    /**
     * Un inventario inicial reversado no cuenta: permite volver a cargarlo bien.
     */
    public function tieneInventarioInicial(Material $material): bool
    {
        return MovimientoMaterial::query()
            ->where('material_id', $material->id)
            ->where('tipo', TipoMovimientoMaterial::INVENTARIO_INICIAL)
            ->whereNotIn('id', MovimientoMaterial::query()->whereNotNull('movimiento_reversado_id')->select('movimiento_reversado_id'))
            ->exists();
    }
}
