<?php

/*
 * Archivo: app/Support/Concerns/FiltraPorResponsable.php
 *
 * Trait del filtro por línea de negocio (regla 14) para tablas con
 * responsable_id propio.
 * Qué hace: si el usuario tiene línea, LECTURA = su línea + registros sin
 * línea (compartidos); ESCRITURA = todo queda forzado a su línea (salvo los que
 * heredan la línea, como movimientos y líneas vendidas); los compartidos no los
 * puede editar ni borrar. El administrador general no tiene filtro.
 * Los movimientos no filtran la lectura (filtraLectura() = false): BUG-02 y
 * BUG-05 corregidos.
 */

namespace App\Support\Concerns;

use App\Support\AlcanceResponsable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Para modelos con columna "responsable_id" propia (modelos, kits, precios,
 * proveedores, materiales, costos de compra, tarifas de mano de obra, gastos,
 * movimientos). Si el usuario autenticado tiene una línea asignada:
 *
 * - LECTURA: solo ve registros de su línea o sin línea asignada (compartidos).
 * - ESCRITURA: todo lo que cree o edite queda forzado a su propia línea
 *   (salvo modelos que heredan la línea, ver heredaResponsable()),
 *   sin importar qué se haya enviado desde el formulario — así un usuario
 *   de línea no puede "mover" un registro a la otra línea ni crear uno ahí.
 * - COMPARTIDOS: los ve pero no puede editarlos ni borrarlos (si los editara,
 *   el forzado los convertiría en registros de su línea y desaparecerían
 *   para la otra). Solo el administrador general los modifica.
 *
 * Un administrador general (responsable_id = null) no tiene ningún filtro.
 *
 * Límite conocido: un update/delete masivo por query builder
 * (Model::query()->update([...])) no dispara eventos de modelo. El scope sí
 * limita las filas afectadas, pero no se fuerza la línea. No usar ese patrón
 * sobre estos modelos en código que corra con un usuario de línea.
 */
trait FiltraPorResponsable
{
    protected static function bootFiltraPorResponsable(): void
    {
        static::addGlobalScope('responsable', function (Builder $query) {
            if (! AlcanceResponsable::activo() || ! static::filtraLectura()) {
                return;
            }

            $tabla = $query->getModel()->getTable();

            $query->where(function (Builder $q) use ($tabla) {
                $q->where("{$tabla}.responsable_id", AlcanceResponsable::idActual())
                    ->orWhereNull("{$tabla}.responsable_id");
            });
        });

        static::creating(function (Model $model) {
            if (AlcanceResponsable::activo() && ! static::heredaResponsable()) {
                $model->responsable_id = AlcanceResponsable::idActual();
            }
        });

        static::updating(function (Model $model) {
            if (! AlcanceResponsable::activo()) {
                return;
            }

            static::impedirSiEsCompartido($model);
            $model->responsable_id = AlcanceResponsable::idActual();
        });

        static::deleting(function (Model $model) {
            if (AlcanceResponsable::activo()) {
                static::impedirSiEsCompartido($model);
            }
        });
    }

    /**
     * false en registros que siempre se leen a través de otro que ya está
     * filtrado (los movimientos se ven desde su talla o su material). Así el
     * stock no depende de la línea que quedó guardada en cada movimiento
     * (BUG-02): "el stock NO se separa por responsable".
     */
    protected static function filtraLectura(): bool
    {
        return true;
    }

    /**
     * true en registros cuya línea la fija el servicio a partir de lo que
     * afectan (movimientos, líneas vendidas): un movimiento de un SKU de GL
     * es de GL aunque lo registre un usuario de RM desde el POS.
     */
    protected static function heredaResponsable(): bool
    {
        return false;
    }

    private static function impedirSiEsCompartido(Model $model): void
    {
        if ($model->getOriginal('responsable_id') === null) {
            throw new AuthorizationException('Este registro es compartido entre líneas: solo el administrador general puede modificarlo.');
        }
    }
}
