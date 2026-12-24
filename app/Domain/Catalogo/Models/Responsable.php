<?php

/*
 * Archivo: app/Domain/Catalogo/Models/Responsable.php
 *
 * Línea de negocio (RM = deportiva, GL = no deportiva). Tabla: responsables.
 * Qué hace: catálogo (no enum) para que la administración pueda cambiar
 * (regla 14). Los usuarios con responsable_id solo ven y editan su línea; los
 * que no tienen línea son administradores generales.
 * Lo usa: casi todo: modelos, conjuntos, precios, cajas, ventas, usuarios.
 */

namespace App\Domain\Catalogo\Models;

use Illuminate\Database\Eloquent\Model;

class Responsable extends Model
{
    protected $fillable = [
        'codigo',
        'nombre',
        'activo',
    ];

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
        ];
    }
}
