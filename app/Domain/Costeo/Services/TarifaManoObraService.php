<?php

/*
 * Archivo: app/Domain/Costeo/Services/TarifaManoObraService.php
 *
 * Servicio de tarifas de mano de obra con vigencia (reglas 5 y 9).
 * Qué hace: registrar() crea una tarifa nueva para un tipo de prenda +
 * operación + línea y cierra la vigencia de la anterior; rechaza una fecha
 * igual o anterior a una tarifa ya registrada. Nunca sobrescribe.
 * Lo usa: la página "Crear" de Tarifas de mano de obra.
 */

namespace App\Domain\Costeo\Services;

use App\Domain\Costeo\Models\TarifaManoObra;
use App\Support\AlcanceResponsable;
use Carbon\CarbonInterface;
use InvalidArgumentException;

class TarifaManoObraService
{
    /**
     * @param  array{prenda_id: int, operacion: string, forma_pago: mixed, valor: mixed, responsable_id: int, notas?: ?string}  $datos
     */
    public function registrar(array $datos, CarbonInterface $vigenteDesde): TarifaManoObra
    {
        // REV-14: un admin de línea siempre registra en su línea (el filtro la
        // fuerza al guardar); la anterior se busca en esa misma línea.
        if (AlcanceResponsable::activo()) {
            $datos['responsable_id'] = AlcanceResponsable::idActual();
        }

        $misma = fn () => TarifaManoObra::query()
            ->where('prenda_id', $datos['prenda_id'])
            ->where('operacion', $datos['operacion'])
            ->where('responsable_id', $datos['responsable_id']);

        if ($misma()->whereDate('vigente_desde', '>=', $vigenteDesde)->exists()) {
            throw new InvalidArgumentException("Ya hay una tarifa para esa operación desde {$vigenteDesde->format('d/m/Y')} o una fecha posterior; usa una fecha más reciente.");
        }

        $misma()->whereNull('vigente_hasta')->get()
            ->each(fn (TarifaManoObra $anterior) => $anterior->update(['vigente_hasta' => $vigenteDesde->copy()->subDay()]));

        return TarifaManoObra::query()->create([...$datos, 'vigente_desde' => $vigenteDesde, 'vigente_hasta' => null]);
    }
}
