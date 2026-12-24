<?php

/*
 * Archivo: app/Domain/Catalogo/Services/PrecioVentaService.php
 *
 * Servicio de precios de venta (SKU, conjunto, pieza dentro de conjunto).
 * Qué hace:
 *  - vigente(): precio que aplica a una fecha (para conjuntos, primero el de la
 *    talla y si no, el general).
 *  - registrar(): precio nuevo; rechaza si ya hay uno desde esa fecha o
 *    posterior y cierra la vigencia del anterior (regla 9).
 *  - centavos(), centavosPorSku(), centavosDeConjunto(): precios con IVA en
 *    centavos para la venta y el catálogo del POS.
 *  - calcularConIva(): suma el IVA vigente si el precio no lo incluye.
 * Ojo: PrecioVenta se filtra por línea; fuera de AlcanceResponsable::ignorar()
 * un admin de línea no ve precios de la otra línea.
 */

namespace App\Domain\Catalogo\Services;

use App\Domain\Catalogo\Models\Kit;
use App\Domain\Catalogo\Models\KitComponente;
use App\Domain\Catalogo\Models\PrecioVenta;
use App\Domain\Catalogo\Models\Responsable;
use App\Domain\Catalogo\Models\Sku;
use App\Domain\Catalogo\Models\Talla;
use App\Filament\Actions\BorrarErrorDeHoy;
use App\Support\Centavos;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

class PrecioVentaService
{
    public function __construct(
        private readonly ConfiguracionIvaService $configuracionIvaService,
    ) {}

    /**
     * Precio vigente a $fecha. Para un conjunto, $talla busca primero el
     * precio de esa talla y si no hay, el precio general (sin talla).
     */
    public function vigente(Sku|Kit|KitComponente $vendible, ?CarbonInterface $fecha = null, ?Talla $talla = null): ?PrecioVenta
    {
        $fecha ??= Carbon::now();

        if ($talla) {
            $porTalla = $this->vigenteExacto($vendible, $fecha, $talla);

            if ($porTalla) {
                return $porTalla;
            }
        }

        return $this->vigenteExacto($vendible, $fecha, null);
    }

    /**
     * Registra un nuevo precio vigente desde $vigenteDesde, cerrando la
     * vigencia del precio anterior del mismo SKU, conjunto (y talla) o pieza
     * de conjunto (nunca se sobrescribe).
     */
    public function registrar(
        Sku|Kit|KitComponente $vendible,
        float $precio,
        bool $incluyeIva,
        CarbonInterface $vigenteDesde,
        Responsable $responsable,
        string $origen = 'CAPTURA',
        ?string $notas = null,
        ?Talla $talla = null,
        bool $reemplazarErrorDeHoy = false,
    ): PrecioVenta {
        if ($talla && ! $vendible instanceof Kit) {
            throw new InvalidArgumentException('Solo los conjuntos llevan precio por talla: el SKU ya es una talla.');
        }

        $etiqueta = $vendible instanceof KitComponente
            // La pieza puede ser de la otra línea (medias GL en el interior RM): sin filtro (REV-04).
            ? 'La pieza '.($vendible->modelo()->withoutGlobalScopes()->with('prenda')->first()?->prenda?->nombre ?? '').' del conjunto'
            : $this->nombre($vendible).($talla ? " talla {$talla->codigo}" : '');

        if ($reemplazarErrorDeHoy) {
            $this->borrarErrorDeHoy($vendible, $vigenteDesde, $talla);
        }

        if ($this->deTalla($vendible->preciosVenta(), $talla)->whereDate('vigente_desde', '>=', $vigenteDesde)->exists()) {
            throw new InvalidArgumentException(
                "{$etiqueta} ya tiene un precio desde {$vigenteDesde->format('d/m/Y')} o una fecha posterior; usa una fecha más reciente."
            );
        }

        $anterior = $this->vigenteExacto($vendible, $vigenteDesde, $talla);

        if ($anterior && $anterior->vigente_hasta === null) {
            $anterior->update(['vigente_hasta' => $vigenteDesde->copy()->subDay()]);
        }

        return $vendible->preciosVenta()->create([
            'talla_id' => $talla?->id,
            'precio' => $precio,
            'incluye_iva' => $incluyeIva,
            'vigente_desde' => $vigenteDesde,
            'responsable_id' => $responsable->id,
            'origen' => $origen,
            'notas' => $notas,
        ]);
    }

    /**
     * Precio vigente con IVA, en centavos; null si no tiene precio.
     */
    public function centavos(Sku|Kit|KitComponente $vendible, ?Talla $talla = null): ?int
    {
        $precio = $this->vigente($vendible, talla: $talla);

        return $precio ? Centavos::desde($this->calcularConIva($precio)) : null;
    }

    /**
     * Precio vigente con IVA de varias tallas en una sola consulta
     * (sku_id => centavos). Las que no tienen precio no aparecen.
     *
     * @param  iterable<int, int>  $skuIds
     * @return array<int, int>
     */
    public function centavosPorSku(iterable $skuIds, ?CarbonInterface $fecha = null): array
    {
        $fecha ??= Carbon::now();

        return PrecioVenta::query()
            ->where('vendible_type', (new Sku)->getMorphClass())
            ->whereIn('vendible_id', collect($skuIds)->all())
            ->whereNull('talla_id')
            ->whereDate('vigente_desde', '<=', $fecha)
            ->where(fn ($query) => $query->whereNull('vigente_hasta')->orWhereDate('vigente_hasta', '>=', $fecha))
            ->orderBy('vigente_desde')
            ->get()
            ->keyBy('vendible_id') // el más reciente queda último y gana
            ->map(fn (PrecioVenta $precio) => Centavos::desde($this->calcularConIva($precio, $fecha)))
            ->all();
    }

    /**
     * Precios vigentes de un conjunto con IVA, en centavos, por talla
     * (talla_id => centavos; la clave 0 es el precio para todas las tallas).
     *
     * @return array<int, int>
     */
    public function centavosDeConjunto(Kit $kit, ?CarbonInterface $fecha = null): array
    {
        $fecha ??= Carbon::now();

        return $kit->preciosVenta()
            ->whereDate('vigente_desde', '<=', $fecha)
            ->where(fn ($query) => $query->whereNull('vigente_hasta')->orWhereDate('vigente_hasta', '>=', $fecha))
            ->orderBy('vigente_desde')
            ->get()
            ->keyBy(fn (PrecioVenta $precio) => (int) $precio->talla_id)
            ->map(fn (PrecioVenta $precio) => Centavos::desde($this->calcularConIva($precio, $fecha)))
            ->all();
    }

    public function calcularConIva(PrecioVenta $precio, ?CarbonInterface $fecha = null): float
    {
        if ($precio->incluye_iva) {
            return (float) $precio->precio;
        }

        $iva = $this->configuracionIvaService->vigente($fecha ?? $precio->vigente_desde);
        $porcentaje = $iva ? (float) $iva->porcentaje : 0.0;

        return round((float) $precio->precio * (1 + $porcentaje / 100), 2);
    }

    /**
     * Corregir el precio del día (arreglo 7 de la guía): si hay un precio con
     * esa misma fecha que se registró HOY, es un error de hoy y se reemplaza
     * (el anterior vuelve a regir, como con "Borrar (error de hoy)"). Lo de
     * días anteriores nunca se toca (regla 9).
     */
    private function borrarErrorDeHoy(Sku|Kit|KitComponente $vendible, CarbonInterface $vigenteDesde, ?Talla $talla): void
    {
        $deHoy = $this->deTalla($vendible->preciosVenta()->withoutGlobalScopes(), $talla)
            ->whereDate('vigente_desde', $vigenteDesde)
            ->whereDate('created_at', today())
            ->get();

        foreach ($deHoy as $precio) {
            BorrarErrorDeHoy::reabrirAnterior($precio, ['vendible_type', 'vendible_id', 'talla_id']);
            $precio->newQueryWithoutScopes()->whereKey($precio->getKey())->delete();
        }
    }

    /**
     * Cómo lo nombra la familia, sin códigos: "Camiseta deportiva talla 30",
     * "Interior".
     */
    private function nombre(Sku|Kit $vendible): string
    {
        if ($vendible instanceof Kit) {
            return $vendible->nombre;
        }

        $vendible->loadMissing(['modelo' => fn ($q) => $q->withoutGlobalScopes()->with('prenda'), 'talla']);

        return trim(($vendible->modelo?->prenda?->nombre ?? 'El producto')." talla {$vendible->talla?->codigo}");
    }

    private function vigenteExacto(Sku|Kit|KitComponente $vendible, CarbonInterface $fecha, ?Talla $talla): ?PrecioVenta
    {
        return $this->deTalla($vendible->preciosVenta(), $talla)
            ->whereDate('vigente_desde', '<=', $fecha)
            ->where(function ($query) use ($fecha) {
                $query->whereNull('vigente_hasta')->orWhereDate('vigente_hasta', '>=', $fecha);
            })
            ->orderByDesc('vigente_desde')
            ->first();
    }

    private function deTalla(MorphMany $precios, ?Talla $talla): MorphMany
    {
        return $talla
            ? $precios->where('talla_id', $talla->id)
            : $precios->whereNull('talla_id');
    }
}
