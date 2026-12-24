<?php

/*
 * Archivo: app/Domain/Materiales/Importers/ProveedoresImporter.php
 *
 * Importador de la hoja "Proveedores" de la plantilla técnica.
 * Qué hace: crea o actualiza proveedores por nombre.
 * Estado: importación fuera del menú (regla 15); código conservado.
 */

namespace App\Domain\Materiales\Importers;

use App\Domain\Catalogo\Models\Responsable;
use App\Domain\Importacion\Support\ConvierteCeldas;
use App\Domain\Importacion\Support\HojaImporter;
use App\Domain\Materiales\Models\Proveedor;
use App\Models\User;
use App\Support\Codigo;
use InvalidArgumentException;

class ProveedoresImporter extends HojaImporter
{
    use ConvierteCeldas;

    public function nombreHoja(): string
    {
        return 'Proveedores';
    }

    protected function importarFila(array $fila, User $user): void
    {
        $nombre = $this->textoObligatorio($fila['nombre'] ?? null, 'nombre');

        $responsable = null;
        $codigoResponsable = $this->texto($fila['responsable'] ?? null);
        if ($codigoResponsable) {
            $responsable = Responsable::query()->where('codigo', $codigoResponsable)->first();
            if (! $responsable) {
                throw new InvalidArgumentException("responsable \"{$codigoResponsable}\" no existe.");
            }
        }

        // El código lo pone el sistema (TEXTILES_PAZ); el de la plantilla solo
        // sirve para que las otras hojas nombren a este proveedor.
        $proveedor = Proveedor::query()->updateOrCreate(
            ['codigo' => Codigo::segmento($nombre)],
            [
                'nombre' => $nombre,
                'ruc' => $this->texto($fila['ruc'] ?? null),
                'telefono' => $this->texto($fila['telefono'] ?? null),
                'que_provee' => $this->texto($fila['que_provee'] ?? null),
                'responsable_id' => $responsable?->id,
                'notas' => $this->texto($fila['notas'] ?? null),
            ],
        );

        if ($escrito = $this->texto($fila['codigo_proveedor'] ?? null)) {
            $this->codigos()->recordar('proveedor', $escrito, $proveedor->codigo);
        }
    }
}
