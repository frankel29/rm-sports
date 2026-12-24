<?php

/*
 * Archivo: app/Domain/Ventas/Services/DemandaService.php
 *
 * Servicio de demanda no atendida.
 * Qué hace: registra producto + talla (+ SKU si existe), cantidad y canal, con
 * la línea del producto. Lo usa el botón "No había" de la pantalla de venta.
 */

namespace App\Domain\Ventas\Services;

use App\Domain\Catalogo\Models\Modelo;
use App\Domain\Catalogo\Models\Sku;
use App\Domain\Ventas\Enums\Canal;
use App\Domain\Ventas\Models\DemandaNoAtendida;
use App\Models\User;
use App\Support\AlcanceResponsable;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * Lo que un cliente pidió y no se pudo vender (sin stock, o una talla que no
 * se fabrica). Es la señal de demanda que el inventario por sí solo no ve.
 */
class DemandaService
{
    public function registrar(
        Modelo $modelo,
        ?int $tallaId,
        User $user,
        int $cantidad = 1,
        Canal $canal = Canal::LOCAL,
        ?string $nota = null,
    ): DemandaNoAtendida {
        if ($cantidad < 1) {
            throw new InvalidArgumentException('La cantidad debe ser mayor que cero.');
        }

        return AlcanceResponsable::ignorar(function () use ($modelo, $tallaId, $user, $cantidad, $canal, $nota) {
            $sku = $tallaId
                ? Sku::query()->where('modelo_id', $modelo->id)->where('talla_id', $tallaId)->first()
                : null;

            return DemandaNoAtendida::query()->create([
                'modelo_id' => $modelo->id,
                'talla_id' => $tallaId,
                'sku_id' => $sku?->id,
                'responsable_id' => $modelo->responsable_id,
                'cantidad' => $cantidad,
                'canal' => $canal,
                'fecha_hecho' => Carbon::today(),
                'user_id' => $user->id,
                'nota' => $nota,
            ]);
        });
    }
}
