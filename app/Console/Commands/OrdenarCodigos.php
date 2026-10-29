<?php

namespace App\Console\Commands;

use App\Domain\Catalogo\Models\Colegio;
use App\Domain\Catalogo\Models\Kit;
use App\Domain\Catalogo\Models\Modelo;
use App\Domain\Catalogo\Models\Prenda;
use App\Domain\Catalogo\Models\Sku;
use App\Domain\Materiales\Models\Material;
use App\Domain\Materiales\Models\Proveedor;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Vuelve a armar todos los códigos con el estándar (App\Support\Codigo) para
 * que los datos cargados antes queden igual que los nuevos. Los registros se
 * enlazan por id, así que cambiar un código no rompe nada.
 */
class OrdenarCodigos extends Command
{
    protected $signature = 'codigos:ordenar {--simular : Muestra los cambios sin guardarlos}';

    protected $description = 'Arma de nuevo todos los códigos con el estándar COLEGIO-PRENDA-TALLA';

    /**
     * En este orden: cada código usa los de los anteriores (el del producto
     * usa el del colegio y el de la prenda).
     *
     * @var array<int, class-string<Model>>
     */
    private const MODELOS = [Colegio::class, Prenda::class, Proveedor::class, Material::class, Modelo::class, Kit::class, Sku::class];

    public function handle(): int
    {
        $simular = (bool) $this->option('simular');
        $cambios = [];

        DB::beginTransaction();

        try {
            foreach (self::MODELOS as $clase) {
                $registros = $clase::query()->withoutGlobalScopes()->orderBy('id')->get();
                $antes = $registros->pluck('codigo', 'id');

                // Primero se liberan los códigos para que ninguno choque con uno
                // que todavía no se ha renombrado.
                $clase::query()->withoutGlobalScopes()->update(['codigo' => DB::raw("CONCAT('TMP-', id)")]);

                foreach ($registros as $registro) {
                    $registro->codigo = 'TMP-'.$registro->id;
                    $registro->syncOriginalAttribute('codigo');
                    $registro->regenerarCodigo();

                    if ($antes[$registro->id] !== $registro->codigo) {
                        $cambios[] = [class_basename($clase), $antes[$registro->id], $registro->codigo];
                    }
                }
            }

            $simular ? DB::rollBack() : DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        $this->table(['Qué', 'Antes', 'Ahora'], $cambios);
        $this->info(($simular ? 'Simulación: no se guardó nada. ' : '').count($cambios).' código(s) '.($simular ? 'cambiarían' : 'ordenados').'.');

        return self::SUCCESS;
    }
}
