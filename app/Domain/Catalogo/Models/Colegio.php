<?php

/*
 * Archivo: app/Domain/Catalogo/Models/Colegio.php
 *
 * Colegio (cliente institucional). Tabla: colegios.
 * Qué hace: guarda nombre, contacto y estado; arma su código UE + hasta 3
 * iniciales (UEHM) al crearse; no se borra si ya tiene productos o conjuntos
 * (se desactiva). No lleva línea RM/GL: ambas líneas venden al mismo colegio.
 * Lo usa: Productos, Conjuntos, Inventario, la pantalla de venta y los códigos
 * de producto y conjunto.
 */

namespace App\Domain\Catalogo\Models;

use App\Support\Codigo;
use App\Support\Concerns\GeneraCodigo;
use App\Support\Concerns\SeBorraSoloSinUso;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Colegio extends Model
{
    use GeneraCodigo;
    use SeBorraSoloSinUso;

    /**
     * Palabras que no aportan inicial cuando el nombre viene todo en minúsculas.
     */
    private const PALABRAS_MENORES = ['de', 'del', 'la', 'las', 'los', 'el', 'y', 'e'];

    protected $fillable = [
        'nombre',
        'contacto',
        'telefono',
        'es_generico',
        'activo',
        'notas',
    ];

    protected function casts(): array
    {
        return [
            'es_generico' => 'boolean',
            'activo' => 'boolean',
        ];
    }

    /**
     * "UE" + hasta 3 iniciales en mayúscula del nombre (sin "Unidad Educativa"):
     * "Unidad Educativa Hermano Miguel" → UEHM, "Victoria Vascones Cuvi" → UEVVC.
     */
    public function codigoBase(): string
    {
        $resto = preg_replace('/^\s*unidad\s+educativa\b/iu', '', trim((string) $this->nombre));
        $palabras = preg_split('/[\s\-.,]+/u', (string) $resto, -1, PREG_SPLIT_NO_EMPTY);
        $palabras = array_filter($palabras, fn (string $p) => preg_match('/^\p{L}/u', $p) === 1);

        $mayusculas = array_filter($palabras, fn (string $p) => mb_strtoupper(mb_substr($p, 0, 1)) === mb_substr($p, 0, 1));
        $elegidas = $mayusculas ?: array_filter($palabras, fn (string $p) => ! in_array(mb_strtolower($p), self::PALABRAS_MENORES, true));

        $iniciales = implode('', array_map(fn (string $p) => mb_substr($p, 0, 1), array_slice(array_values($elegidas), 0, 3)));

        return 'UE'.mb_strtoupper(Str::ascii($iniciales));
    }

    /**
     * El código que tendría un colegio nuevo con ese nombre (para mostrarlo
     * mientras se escribe).
     */
    public static function codigoPara(string $nombre): string
    {
        $colegio = new static(['nombre' => $nombre]);

        return Codigo::unico($colegio, $colegio->codigoBase());
    }

    public function modelos(): HasMany
    {
        return $this->hasMany(Modelo::class);
    }

    public function conjuntos(): HasMany
    {
        return $this->hasMany(Kit::class);
    }

    public function motivoParaNoBorrar(): ?string
    {
        return $this->modelos()->withoutGlobalScopes()->exists() || $this->conjuntos()->withoutGlobalScopes()->exists()
            ? 'Este colegio tiene productos: desactívalo en vez de borrarlo.'
            : null;
    }
}
