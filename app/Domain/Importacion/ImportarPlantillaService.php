<?php

/*
 * Archivo: app/Domain/Importacion/ImportarPlantillaService.php
 *
 * Orquestador de la importación de Excel.
 * Qué hace: si el libro es una hoja de precios, delega en
 * ImportarHojaDePreciosService; si es la plantilla técnica, recorre las hojas
 * en orden fijo con su importador (proveedores, materiales, BOM, costos, mano
 * de obra, gastos, inventario de materiales). Previsualiza sin guardar o
 * confirma todo dentro de una transacción.
 * Estado: fuera del menú (regla 15); código conservado.
 */

namespace App\Domain\Importacion;

use App\Domain\Importacion\DTO\ImportacionResultado;
use App\Domain\Importacion\HojaDePrecios\ImportarHojaDePreciosService;
use App\Domain\Importacion\Support\CodigosDeLaPlantilla;
use App\Domain\Importacion\Support\HojaImporter;
use App\Domain\Importacion\Support\LectorExcel;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ImportarPlantillaService
{
    /**
     * Orden fijo de hojas: cada una puede referenciar códigos definidos en
     * una hoja anterior (ver Instrucciones de la plantilla).
     */
    private const ORDEN_HOJAS = [
        'Proveedores',
        'Materiales',
        'Consumo_por_prenda',
        'Costo_reventa',
        'Mano_de_obra',
        'Gastos_mensuales',
        'Inventario_materiales',
    ];

    /**
     * Hojas de la plantilla técnica anterior que ahora carga la hoja de
     * precios (con códigos generados por el sistema).
     */
    private const HOJAS_REEMPLAZADAS = ['Colegios', 'Prendas', 'Tallas', 'Modelos', 'Conjuntos', 'Precios', 'Inventario_prendas'];

    /**
     * @param  array<string, HojaImporter>  $importadores  nombre de hoja => importador
     */
    public function __construct(
        private readonly LectorExcel $lector,
        private readonly array $importadores,
    ) {}

    /**
     * Ejecuta la importación completa dentro de una transacción que siempre
     * se revierte, para mostrar los errores por fila sin persistir nada.
     *
     * @return array<string, ImportacionResultado>
     */
    public function previsualizarTodo(string $rutaArchivo, User $user): array
    {
        DB::beginTransaction();

        try {
            return $this->ejecutarTodos($rutaArchivo, $user);
        } finally {
            DB::rollBack();
        }
    }

    /**
     * Ejecuta la importación completa y la confirma solo si ninguna hoja
     * tuvo errores; si alguna falló, revierte todo (todo o nada).
     *
     * @return array<string, ImportacionResultado>
     */
    public function confirmarTodo(string $rutaArchivo, User $user): array
    {
        DB::beginTransaction();

        $resultados = $this->ejecutarTodos($rutaArchivo, $user);

        $huboErrores = collect($resultados)->contains(fn (ImportacionResultado $r) => $r->conError());

        if ($huboErrores) {
            DB::rollBack();
        } else {
            DB::commit();
        }

        return $resultados;
    }

    /**
     * @return array<string, ImportacionResultado>
     */
    private function ejecutarTodos(string $rutaArchivo, User $user): array
    {
        $spreadsheet = $this->lector->cargar($rutaArchivo);

        // La hoja de precios de la familia (una hoja por colegio) tiene su propio importador.
        if (ImportarHojaDePreciosService::reconoce($spreadsheet)) {
            return app(ImportarHojaDePreciosService::class)->importar($spreadsheet, $user);
        }

        app(CodigosDeLaPlantilla::class)->reiniciar();
        $resultados = [];

        foreach (self::HOJAS_REEMPLAZADAS as $hoja) {
            if ($this->lector->extraerHoja($spreadsheet, $hoja) !== []) {
                $resultados[$hoja] = new ImportacionResultado($hoja, 0, 1, [1 => 'Esta hoja ya no se usa: colegios, productos, precios y cantidades se cargan con la hoja de precios.']);
            }
        }

        foreach (self::ORDEN_HOJAS as $hoja) {
            $importador = $this->importadores[$hoja] ?? null;

            if (! $importador) {
                continue;
            }

            $filas = $this->lector->extraerHoja($spreadsheet, $hoja);
            $resultados[$hoja] = $importador->importar($filas, $user);
        }

        return $resultados;
    }
}
