<?php

/*
 * Archivo: app/Domain/Catalogo/Services/ConfiguracionIvaService.php
 *
 * Servicio del IVA con vigencia.
 * Qué hace: vigente(fecha) devuelve el porcentaje que aplica ese día;
 * registrar() crea uno nuevo y cierra la vigencia del anterior (nunca
 * sobrescribe).
 * Ojo: no valida si ya existe un IVA con fecha posterior (PrecioVentaService sí).
 * Lo usa: PrecioVentaService::calcularConIva().
 */

namespace App\Domain\Catalogo\Services;

use App\Domain\Catalogo\Models\ConfiguracionIva;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

class ConfiguracionIvaService
{
    public function vigente(?CarbonInterface $fecha = null): ?ConfiguracionIva
    {
        $fecha ??= Carbon::now();

        return ConfiguracionIva::query()
            ->whereDate('vigente_desde', '<=', $fecha)
            ->where(function ($query) use ($fecha) {
                $query->whereNull('vigente_hasta')->orWhereDate('vigente_hasta', '>=', $fecha);
            })
            ->orderByDesc('vigente_desde')
            ->first();
    }

    /**
     * Registra un nuevo porcentaje de IVA vigente desde $vigenteDesde, cerrando
     * la vigencia del porcentaje anterior (nunca se sobrescribe un registro).
     */
    public function registrar(float $porcentaje, CarbonInterface $vigenteDesde): ConfiguracionIva
    {
        if (ConfiguracionIva::query()->whereDate('vigente_desde', '>=', $vigenteDesde)->exists()) {
            throw new InvalidArgumentException("Ya hay un IVA desde {$vigenteDesde->format('d/m/Y')} o una fecha posterior; usa una fecha más reciente.");
        }

        $anterior = $this->vigente($vigenteDesde);

        if ($anterior && $anterior->vigente_hasta === null) {
            $anterior->update(['vigente_hasta' => $vigenteDesde->copy()->subDay()]);
        }

        return ConfiguracionIva::create([
            'porcentaje' => $porcentaje,
            'vigente_desde' => $vigenteDesde,
        ]);
    }
}
