<?php

/*
 * Archivo: app/Domain/Catalogo/Services/UnirCatalogoService.php
 *
 * Une colegios o tipos de prenda repetidos (BUG-09 y BUG-10, parte B).
 * Solo el administrador general, porque afecta a las dos líneas.
 * Qué hace, en una sola transacción (o se une todo o nada):
 *  - unirColegios(): los productos y conjuntos del repetido pasan al que se
 *    queda, se rearman sus códigos (y los de sus tallas), se anota en el que
 *    se queda y el repetido se borra (ya no tiene nada: regla 18).
 *  - unirPrendas(): lo mismo con productos y tarifas de mano de obra.
 *  - choques(): productos que quedarían repetidos (mismo colegio, tipo de
 *    prenda, color y género). Si hay choques no se une: los productos con
 *    historia no se mezclan; se resuelven a mano.
 * Ventas, movimientos y precios no cambian: apuntan a la talla (id).
 * Lo usan: las acciones "Unir con…" de Colegios y Tipos de prenda.
 */

namespace App\Domain\Catalogo\Services;

use App\Domain\Catalogo\Models\Colegio;
use App\Domain\Catalogo\Models\Kit;
use App\Domain\Catalogo\Models\Modelo;
use App\Domain\Catalogo\Models\Prenda;
use App\Domain\Catalogo\Models\Sku;
use App\Domain\Costeo\Models\TarifaManoObra;
use App\Models\User;
use App\Support\AlcanceResponsable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class UnirCatalogoService
{
    /**
     * @return array{productos: int, conjuntos: int}
     */
    public function unirColegios(Colegio $repetido, Colegio $seQueda, User $user): array
    {
        $this->validar($repetido, $seQueda, $user);

        // REV-13: sus productos desaparecerían de la venta.
        if (! $seQueda->refresh()->activo) {
            throw new InvalidArgumentException("\"{$seQueda->nombre}\" está desactivado: actívalo primero o elige el otro como el que se queda.");
        }

        $choques = $this->choques($this->productos()->where('colegio_id', $repetido->id)->get(), colegioId: $seQueda->id);
        $conjuntosDelQueSeQueda = Kit::query()->withoutGlobalScopes()->where('colegio_id', $seQueda->id)->pluck('nombre')
            ->map(fn ($n) => NombresCatalogo::normalizar(str_ireplace($seQueda->nombre, '', $n)));
        $choques = $choques->merge(Kit::query()->withoutGlobalScopes()->where('colegio_id', $repetido->id)->get()
            ->filter(fn (Kit $k) => $conjuntosDelQueSeQueda->contains(NombresCatalogo::normalizar(str_ireplace($repetido->nombre, '', $k->nombre))))
            ->map(fn (Kit $k) => "conjunto {$k->nombre} ({$k->codigo})")->toBase());
        $this->sinChoques($choques);

        return AlcanceResponsable::ignorar(fn () => DB::transaction(function () use ($repetido, $seQueda, $user) {
            $productos = $this->productos()->where('colegio_id', $repetido->id)->get();
            $conjuntos = Kit::query()->withoutGlobalScopes()->where('colegio_id', $repetido->id)->get();

            $productos->each(fn (Modelo $m) => $this->mover($m, ['colegio_id' => $seQueda->id]));
            $conjuntos->each(function (Kit $k) use ($seQueda, $repetido) {
                // REV-13: "Interior Victoria Vascones Cuvi" → "Interior".
                $nombre = trim(preg_replace('/\s+/', ' ', str_ireplace($repetido->nombre, '', $k->nombre))) ?: $k->nombre;
                $k->forceFill(['colegio_id' => $seQueda->id, 'nombre' => $nombre])->saveQuietly();
                $k->regenerarCodigo();
            });

            $this->conservarContacto($repetido, $seQueda);
            $this->anotar($seQueda->refresh(), "Se unió \"{$repetido->nombre}\" ({$repetido->codigo})", $productos->count(), $user);
            $repetido->delete();

            return ['productos' => $productos->count(), 'conjuntos' => $conjuntos->count()];
        }));
    }

    /**
     * @return array{productos: int, tarifas: int}
     */
    public function unirPrendas(Prenda $repetida, Prenda $seQueda, User $user): array
    {
        $this->validar($repetida, $seQueda, $user);

        $choques = $this->choques($this->productos()->where('prenda_id', $repetida->id)->get(), prendaId: $seQueda->id);
        // REV-13: no quedan dos tarifas vigentes para la misma operación y línea.
        $abiertas = TarifaManoObra::query()->withoutGlobalScopes()->where('prenda_id', $seQueda->id)->whereNull('vigente_hasta')->get();
        $choques = $choques->merge(TarifaManoObra::query()->withoutGlobalScopes()->where('prenda_id', $repetida->id)->whereNull('vigente_hasta')->get()
            ->filter(fn (TarifaManoObra $t) => $abiertas->contains(fn (TarifaManoObra $o) => NombresCatalogo::normalizar($o->operacion) === NombresCatalogo::normalizar($t->operacion)
                && $o->responsable_id === $t->responsable_id))
            ->map(fn (TarifaManoObra $t) => "tarifa vigente de {$t->operacion}")->toBase());
        $this->sinChoques($choques);

        return AlcanceResponsable::ignorar(fn () => DB::transaction(function () use ($repetida, $seQueda, $user) {
            $productos = $this->productos()->where('prenda_id', $repetida->id)->get();
            $tarifas = TarifaManoObra::query()->withoutGlobalScopes()->where('prenda_id', $repetida->id)->update(['prenda_id' => $seQueda->id]);

            $productos->each(fn (Modelo $m) => $this->mover($m, ['prenda_id' => $seQueda->id]));

            $nota = trim(($seQueda->notas ? $seQueda->notas."\n" : '')
                ."Se unió \"{$repetida->nombre}\" ({$repetida->codigo}) el ".now()->format('d/m/Y')." por {$user->name}.");
            $seQueda->forceFill(['notas' => $nota])->saveQuietly();
            $repetida->delete();

            return ['productos' => $productos->count(), 'tarifas' => $tarifas];
        }));
    }

    /**
     * Productos que, al moverse, quedarían iguales a uno que ya existe
     * (mismo colegio, tipo de prenda, color y género): "Saco celeste".
     *
     * @param  Collection<int, Modelo>  $productos
     * @return Collection<int, string>
     */
    public function choques(Collection $productos, ?int $colegioId = null, ?int $prendaId = null): Collection
    {
        return $productos->filter(function (Modelo $m) use ($colegioId, $prendaId) {
            return $this->productos()
                ->where('colegio_id', $colegioId ?? $m->colegio_id)
                ->where('prenda_id', $prendaId ?? $m->prenda_id)
                ->whereKeyNot($m->id)
                ->get()
                ->contains(fn (Modelo $otro) => NombresCatalogo::normalizar($otro->color) === NombresCatalogo::normalizar($m->color)
                    && $this->genero($otro) === $this->genero($m));
        })->map(fn (Modelo $m) => trim("{$m->prenda->nombre} {$m->color}")." ({$m->codigo})")->values()->toBase();
    }

    /** REV-13: "Unisex" y sin género son lo mismo. */
    private function genero(Modelo $modelo): string
    {
        return $modelo->genero?->value ?? 'UNISEX';
    }

    /**
     * REV-13: el contacto y el teléfono del repetido no se pierden: llenan
     * los vacíos del que se queda; si ya tenía otros, quedan en las notas.
     */
    private function conservarContacto(Colegio $repetido, Colegio $seQueda): void
    {
        $cambios = [];
        $aparte = [];

        foreach (['contacto' => 'contacto', 'telefono' => 'teléfono'] as $campo => $nombre) {
            $valor = trim((string) $repetido->{$campo});

            if ($valor === '' || $valor === trim((string) $seQueda->{$campo})) {
                continue;
            }

            blank($seQueda->{$campo}) ? $cambios[$campo] = $valor : $aparte[] = "{$nombre} {$valor}";
        }

        if ($aparte) {
            $cambios['notas'] = trim(($seQueda->notas ? $seQueda->notas."\n" : '').'Del colegio unido: '.implode(', ', $aparte).'.');
        }

        if ($cambios) {
            $seQueda->forceFill($cambios)->saveQuietly();
        }
    }

    private function productos()
    {
        return Modelo::query()->withoutGlobalScopes()->with('prenda');
    }

    private function validar($repetido, $seQueda, User $user): void
    {
        if (! $user->esAdminGeneral()) {
            throw new InvalidArgumentException('Solo el administrador general puede unir: afecta a las dos líneas.');
        }

        if ($repetido->is($seQueda)) {
            throw new InvalidArgumentException('Elige otro: no se puede unir consigo mismo.');
        }
    }

    private function sinChoques(Collection $choques): void
    {
        if ($choques->isNotEmpty()) {
            throw new InvalidArgumentException('No se unió: quedarían repetidos estos productos: '.$choques->join(', ')
                .'. Desactiva uno (y pasa su stock con un ajuste) o cámbiale el color, y vuelve a intentar.');
        }
    }

    /**
     * Cambia el colegio o el tipo de prenda del producto y rearma su código y
     * los de sus tallas. Sin eventos: el filtro por línea no debe tocarlo.
     */
    private function mover(Modelo $modelo, array $cambios): void
    {
        $modelo->forceFill($cambios)->saveQuietly();
        $modelo->regenerarCodigo();

        Sku::query()->withoutGlobalScopes()->where('modelo_id', $modelo->id)->get()
            ->each(fn (Sku $sku) => $sku->regenerarCodigo());
    }

    private function anotar(Colegio $colegio, string $que, int $productos, User $user): void
    {
        $linea = "{$que} con {$productos} producto(s) el ".now()->format('d/m/Y')." por {$user->name}.";
        $colegio->forceFill(['notas' => trim(($colegio->notas ? $colegio->notas."\n" : '').$linea)])->saveQuietly();
    }
}
