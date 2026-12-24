<?php

/*
 * Archivo: app/Providers/ImportacionServiceProvider.php
 *
 * Registra los servicios de la importación de Excel: la memoria de códigos y
 * ImportarPlantillaService con un importador por hoja de la plantilla técnica.
 * Estado: importación fuera del menú (regla 15); código conservado.
 */

namespace App\Providers;

use App\Domain\Costeo\Importers\GastosMensualesImporter;
use App\Domain\Costeo\Importers\ManoDeObraImporter;
use App\Domain\Importacion\ImportarPlantillaService;
use App\Domain\Importacion\Support\CodigosDeLaPlantilla;
use App\Domain\Importacion\Support\HojaImporter;
use App\Domain\Importacion\Support\LectorExcel;
use App\Domain\Inventario\Importers\InventarioMaterialesImporter;
use App\Domain\Materiales\Importers\ConsumoPorPrendaImporter;
use App\Domain\Materiales\Importers\CostoReventaImporter;
use App\Domain\Materiales\Importers\MaterialesImporter;
use App\Domain\Materiales\Importers\ProveedoresImporter;
use Illuminate\Support\ServiceProvider;

class ImportacionServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CodigosDeLaPlantilla::class);

        $this->app->singleton(ImportarPlantillaService::class, function ($app) {
            $importadores = [];

            foreach ($this->clasesImportadores() as $clase) {
                /** @var HojaImporter $importador */
                $importador = $app->make($clase);
                $importadores[$importador->nombreHoja()] = $importador;
            }

            return new ImportarPlantillaService($app->make(LectorExcel::class), $importadores);
        });
    }

    /**
     * @return array<int, class-string<HojaImporter>>
     */
    private function clasesImportadores(): array
    {
        return [
            ProveedoresImporter::class,
            MaterialesImporter::class,
            ConsumoPorPrendaImporter::class,
            CostoReventaImporter::class,
            ManoDeObraImporter::class,
            GastosMensualesImporter::class,
            InventarioMaterialesImporter::class,
        ];
    }
}
