<?php

/*
 * Archivo: app/Domain/Importacion/HojaDePrecios/ImportarHojaDePreciosService.php
 *
 * Importa la "hoja de precios" que llenaba la familia (una pestaña por colegio
 * + pestaña "Conjuntos"/"Paquetes").
 * Qué hace: crea colegios, productos, tallas, precios, conteo inicial y
 * conjuntos (interior con parte fija de la otra línea) sin que nadie escriba
 * códigos. Todo o nada: si hay errores no guarda.
 * Estado: fuera del menú desde 2026-11-02 (regla 15); se abre solo en
 * /admin/importar-plantilla. No construir nada nuevo sobre él.
 */

namespace App\Domain\Importacion\HojaDePrecios;

use App\Domain\Catalogo\Enums\CategoriaPrenda;
use App\Domain\Catalogo\Enums\Genero;
use App\Domain\Catalogo\Enums\TipoAbastecimiento;
use App\Domain\Catalogo\Models\Colegio;
use App\Domain\Catalogo\Models\Kit;
use App\Domain\Catalogo\Models\KitComponente;
use App\Domain\Catalogo\Models\Modelo;
use App\Domain\Catalogo\Models\Prenda;
use App\Domain\Catalogo\Models\Responsable;
use App\Domain\Catalogo\Models\Sku;
use App\Domain\Catalogo\Models\Talla;
use App\Domain\Catalogo\Services\PrecioVentaService;
use App\Domain\Catalogo\Services\SkuGeneratorService;
use App\Domain\Importacion\DTO\ImportacionResultado;
use App\Domain\Importacion\Support\ConvierteCeldas;
use App\Domain\Inventario\Enums\TipoMovimientoInventario;
use App\Domain\Inventario\Services\InventarioService;
use App\Models\User;
use App\Support\Centavos;
use App\Support\Codigo;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Shared\Date as FechaExcel;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;

/**
 * Importa la "hoja de precios" que llena la familia (CLAUDE.md regla 15):
 *
 * - Una hoja por colegio: B1 = nombre del colegio, B2 = sigla (opcional: solo
 *   sirve para nombrar el colegio en la hoja de conjuntos), B3 = fecha del
 *   conteo (opcional). Desde la fila 5: Línea | Producto | Talla | Precio |
 *   Cantidad que hay | Notas. Línea y Producto se escriben una vez arriba de
 *   sus tallas (las filas de abajo los heredan), como en la hoja de precios.
 * - Hoja "Conjuntos" (antes "Paquetes"; se aceptan las dos): Colegio (sigla) | Conjunto | Lleva | Parte fija de la otra
 *   línea | Notas. Un producto de la hoja del colegio cuyo nombre aparece aquí
 *   como paquete es un paquete (interior): sus precios son los del paquete y
 *   no lleva cantidad.
 *
 * La familia nunca escribe códigos: el del colegio sale de su nombre
 * (UEHM, ver Colegio::codigoPara) y el producto es UEHM-EXTERIOR.
 * Los precios se toman con IVA incluido y rigen desde el día de la
 * importación.
 */
class ImportarHojaDePreciosService
{
    use ConvierteCeldas;

    public const HOJA_PAQUETES = 'Conjuntos';

    /** Nombre de la pestaña en las plantillas anteriores. */
    public const HOJA_PAQUETES_ANTERIOR = 'Paquetes';

    private const HOJAS_QUE_NO_SON_COLEGIOS = ['Instrucciones', self::HOJA_PAQUETES, self::HOJA_PAQUETES_ANTERIOR, 'Listas'];

    private const FILA_ENCABEZADOS = 5;

    /**
     * Sigla escrita en la hoja (B2) => colegio, para la hoja de conjuntos.
     *
     * @var array<string, Colegio>
     */
    private array $colegiosPorSigla = [];

    public function __construct(
        private readonly PrecioVentaService $precios,
        private readonly InventarioService $inventario,
    ) {}

    public static function reconoce(Spreadsheet $libro): bool
    {
        return self::hojaDeConjuntos($libro) !== null;
    }

    private static function hojaDeConjuntos(Spreadsheet $libro): ?string
    {
        // La plantilla técnica también tiene una pestaña "Conjuntos" (códigos); la
        // de la hoja de precios empieza con la columna "Colegio (sigla)".
        $conjuntos = $libro->getSheetByName(self::HOJA_PAQUETES);
        if ($conjuntos && str_starts_with(mb_strtolower(trim((string) $conjuntos->getCell('A1')->getValue())), 'colegio')) {
            return self::HOJA_PAQUETES;
        }

        return $libro->sheetNameExists(self::HOJA_PAQUETES_ANTERIOR) ? self::HOJA_PAQUETES_ANTERIOR : null;
    }

    /**
     * @return array<string, ImportacionResultado>
     */
    public function importar(Spreadsheet $libro, User $user): array
    {
        $hoy = Carbon::today();
        $paquetes = $this->leerPaquetes($libro);
        $resultados = [];
        $preciosDePaquetes = [];

        foreach ($libro->getWorksheetIterator() as $hoja) {
            if (in_array($hoja->getTitle(), self::HOJAS_QUE_NO_SON_COLEGIOS, true)) {
                continue;
            }

            $resultados[$hoja->getTitle()] = $this->importarColegio($hoja, $paquetes['nombres'], $user, $hoy, $preciosDePaquetes);
        }

        $resultados[self::hojaDeConjuntos($libro)] = $this->importarPaquetes($paquetes, $preciosDePaquetes, $hoy, self::hojaDeConjuntos($libro));

        return $resultados;
    }

    /**
     * @param  array<string, array<string, true>>  $nombresDePaquetes  sigla => [PRODUCTO => true]
     * @param  array<string, array<int, array{talla: Talla, precio: ?float, responsable: Responsable}>>  $preciosDePaquetes
     */
    private function importarColegio(Worksheet $hoja, array $nombresDePaquetes, User $user, CarbonInterface $hoy, array &$preciosDePaquetes): ImportacionResultado
    {
        $errores = [];
        $validas = 0;

        try {
            $colegio = DB::transaction(fn () => $this->colegio($hoja));
            $fechaConteo = $this->fechaDeCelda($hoja->getCell('B3')->getValue()) ?? $hoy;
        } catch (Throwable $e) {
            return new ImportacionResultado($hoja->getTitle(), 0, 1, [2 => $e->getMessage()]);
        }

        $linea = null;
        $producto = null;

        foreach ($this->filas($hoja) as $numero => [$celdaLinea, $celdaProducto, $celdaTalla, $celdaPrecio, $celdaCantidad]) {
            $linea = $this->texto($celdaLinea) ?? $linea;
            $producto = $this->texto($celdaProducto) ?? $producto;
            $talla = $this->textoDeTalla($celdaTalla);

            // Fila de título del producto (sin talla) o vacía: solo fija línea/producto.
            if ($talla === null) {
                continue;
            }

            try {
                DB::transaction(function () use ($colegio, $linea, $producto, $talla, $celdaPrecio, $celdaCantidad, $nombresDePaquetes, $user, $hoy, $fechaConteo, &$preciosDePaquetes) {
                    if ($producto === null) {
                        throw new InvalidArgumentException('Falta el producto (escríbelo arriba de sus tallas).');
                    }

                    $responsable = $this->responsable($linea);
                    $tallaModelo = $this->talla($talla);
                    $precio = $this->monto($celdaPrecio, 'Precio');
                    $cantidad = $this->monto($celdaCantidad, 'Cantidad que hay');

                    if (isset($nombresDePaquetes[$this->siglaDe($colegio)][$this->clave($producto)])) {
                        if ($cantidad !== null) {
                            throw new InvalidArgumentException("{$producto} es un conjunto: no se cuenta. Cuenta cada producto que lleva.");
                        }

                        // Se guarda aunque no tenga precio: de aquí sale la línea dueña del paquete.
                        $preciosDePaquetes[$this->siglaDe($colegio).'|'.$this->clave($producto)][] = [
                            'talla' => $tallaModelo, 'precio' => $precio, 'responsable' => $responsable,
                        ];

                        return;
                    }

                    $modelo = $this->modelo($colegio, $producto, $responsable);
                    $sku = Sku::query()->firstOrCreate(['modelo_id' => $modelo->id, 'talla_id' => $tallaModelo->id]);
                    $sku->setRelation('modelo', $modelo);

                    if ($precio !== null) {
                        $this->registrarPrecio($sku, $precio, $hoy, $responsable);
                    }

                    if ($cantidad !== null) {
                        $this->inventario->registrar($sku, TipoMovimientoInventario::INVENTARIO_INICIAL, $cantidad, $fechaConteo, $user, origen: 'IMPORTACION_MANUAL');
                    }
                });
                $validas++;
            } catch (Throwable $e) {
                $errores[$numero] = $e->getMessage();
            }
        }

        return new ImportacionResultado($hoja->getTitle(), $validas, count($errores), $errores);
    }

    /**
     * @param  array{filas: array<int, array{sigla: ?string, paquete: ?string, lleva: ?string, parte_fija: mixed}>, nombres: array<string, array<string, true>>}  $paquetes
     * @param  array<string, array<int, array{talla: Talla, precio: ?float, responsable: Responsable}>>  $preciosDePaquetes
     */
    private function importarPaquetes(array $paquetes, array $preciosDePaquetes, CarbonInterface $hoy, string $nombreHoja): ImportacionResultado
    {
        $errores = [];
        $validas = 0;

        foreach ($paquetes['filas'] as $numero => $fila) {
            try {
                DB::transaction(function () use ($fila, $preciosDePaquetes, $hoy) {
                    $sigla = strtoupper($this->textoObligatorio($fila['sigla'], 'Colegio'));
                    $colegio = $this->colegiosPorSigla[$sigla]
                        ?? Colegio::query()->where('codigo', $sigla)->first()
                        ?? throw new InvalidArgumentException("No hay hoja de colegio con la sigla \"{$fila['sigla']}\".");
                    $nombrePaquete = $this->textoObligatorio($fila['paquete'], 'Paquete');
                    $lleva = $this->textoObligatorio($fila['lleva'], 'Lleva');

                    $pieza = Modelo::query()->where('codigo', $this->codigoModelo($colegio, $lleva))->first()
                        ?? throw new InvalidArgumentException("{$lleva} no está en la hoja de {$colegio->nombre}: agrégalo con sus tallas.");

                    $precios = $preciosDePaquetes[$this->siglaDe($colegio).'|'.$this->clave($nombrePaquete)] ?? [];
                    $responsable = $precios[0]['responsable'] ?? null;
                    $kit = $this->kit($colegio, $nombrePaquete, $responsable);

                    $componente = KitComponente::query()->updateOrCreate(['kit_id' => $kit->id, 'modelo_id' => $pieza->id], ['cantidad' => 1]);

                    $parteFija = $this->monto($fila['parte_fija'], 'Parte fija de la otra línea');
                    if ($parteFija !== null) {
                        $this->registrarPrecio($componente, $parteFija, $hoy, $kit->responsable);
                    }

                    foreach ($precios as $precio) {
                        if ($precio['precio'] !== null) {
                            $this->registrarPrecio($kit, $precio['precio'], $hoy, $kit->responsable, $precio['talla']);
                        }
                    }
                });
                $validas++;
            } catch (Throwable $e) {
                $errores[$numero] = $e->getMessage();
            }
        }

        return new ImportacionResultado($nombreHoja, $validas, count($errores), $errores);
    }

    /**
     * @return array{filas: array<int, array{sigla: ?string, paquete: ?string, lleva: ?string, parte_fija: mixed}>, nombres: array<string, array<string, true>>}
     */
    private function leerPaquetes(Spreadsheet $libro): array
    {
        $hoja = $libro->getSheetByName(self::hojaDeConjuntos($libro));
        $filas = [];
        $nombres = [];
        $sigla = null;
        $paquete = null;

        for ($fila = 2; $fila <= $hoja->getHighestDataRow(); $fila++) {
            [$a, $b, $c, $d] = array_map(fn ($col) => $this->valor($hoja, $col.$fila), ['A', 'B', 'C', 'D']);
            $lleva = $this->texto($c);

            if ($this->texto($a) === null && $this->texto($b) === null && $lleva === null) {
                continue;
            }

            $sigla = $this->texto($a) ?? $sigla;
            $paquete = $this->texto($b) ?? $paquete;
            $filas[$fila] = ['sigla' => $sigla, 'paquete' => $paquete, 'lleva' => $lleva, 'parte_fija' => $d];

            if ($sigla && $paquete) {
                $nombres[strtoupper($sigla)][$this->clave($paquete)] = true;
            }
        }

        return ['filas' => $filas, 'nombres' => $nombres];
    }

    /**
     * @return iterable<int, array{0: mixed, 1: mixed, 2: mixed, 3: mixed, 4: mixed}>
     */
    private function filas(Worksheet $hoja): iterable
    {
        for ($fila = self::FILA_ENCABEZADOS + 1; $fila <= $hoja->getHighestDataRow(); $fila++) {
            yield $fila => array_map(fn ($col) => $this->valor($hoja, $col.$fila), ['A', 'B', 'C', 'D', 'E']);
        }
    }

    /** Valor escrito en la celda; las fórmulas no se calculan (se leen vacías). */
    private function valor(Worksheet $hoja, string $celda): mixed
    {
        $valor = $hoja->getCell($celda)->getValue();

        return is_string($valor) && str_starts_with($valor, '=') ? null : $valor;
    }

    private function colegio(Worksheet $hoja): Colegio
    {
        $nombre = $this->texto($this->valor($hoja, 'B1'))
            ?? throw new InvalidArgumentException('Falta el nombre del colegio en la celda B1.');
        $sigla = $this->texto($this->valor($hoja, 'B2'));

        // Se reconoce por el nombre (o por la sigla, si se cargó antes con ella);
        // si es nuevo, el código sale del nombre.
        $colegio = Colegio::query()->whereRaw('LOWER(TRIM(nombre)) = ?', [mb_strtolower(trim($nombre))])->first()
            ?? ($sigla ? Colegio::query()->where('codigo', strtoupper($sigla))->first() : null)
            ?? Colegio::query()->create(['nombre' => $nombre]);

        $this->colegiosPorSigla[strtoupper($sigla ?? $colegio->codigo)] = $colegio;

        return $colegio;
    }

    /**
     * La sigla con que la hoja de conjuntos nombra a este colegio.
     */
    private function siglaDe(Colegio $colegio): string
    {
        foreach ($this->colegiosPorSigla as $sigla => $deLaHoja) {
            if ($deLaHoja->is($colegio)) {
                return $sigla;
            }
        }

        return $colegio->codigo;
    }

    private function responsable(?string $linea): Responsable
    {
        $codigo = strtoupper((string) $linea);

        return Responsable::query()->where('codigo', $codigo)->first()
            ?? throw new InvalidArgumentException($linea ? "La línea \"{$linea}\" no existe: usa RM o GL." : 'Falta la línea (RM o GL).');
    }

    private function modelo(Colegio $colegio, string $producto, Responsable $responsable): Modelo
    {
        $prenda = Prenda::query()->firstOrCreate(
            ['codigo' => $this->clave($producto)],
            ['nombre' => $producto, 'categoria' => $responsable->codigo === 'RM' ? CategoriaPrenda::DEPORTIVO : CategoriaPrenda::ESCOLAR],
        );

        $modelo = Modelo::query()->firstOrCreate(
            ['codigo' => $this->codigoModelo($colegio, $producto)],
            [
                'colegio_id' => $colegio->id,
                'prenda_id' => $prenda->id,
                'genero' => Genero::UNISEX,
                // RM casi todo lo fabrica y GL casi todo lo compra; se corrige en el panel.
                'tipo_abastecimiento' => $responsable->codigo === 'RM' ? TipoAbastecimiento::FABRICADO : TipoAbastecimiento::COMPRADO,
                'responsable_id' => $responsable->id,
            ],
        );

        if ($modelo->responsable_id !== $responsable->id) {
            throw new InvalidArgumentException("{$producto} ya está registrado en la otra línea.");
        }

        return $modelo;
    }

    private function kit(Colegio $colegio, string $paquete, ?Responsable $responsable): Kit
    {
        $codigo = $this->codigoModelo($colegio, $paquete);
        $kit = Kit::query()->where('codigo', $codigo)->first();

        if ($kit) {
            return $kit;
        }

        if (! $responsable) {
            throw new InvalidArgumentException("Escribe {$paquete} en la hoja de {$colegio->nombre} con su línea y sus precios por talla.");
        }

        return Kit::query()->create([
            'colegio_id' => $colegio->id,
            'nombre' => $paquete,
            'responsable_id' => $responsable->id,
        ]);
    }

    private function talla(string $codigo): Talla
    {
        return app(SkuGeneratorService::class)->talla($codigo);
    }

    private function registrarPrecio(Sku|Kit|KitComponente $vendible, float $precio, CarbonInterface $desde, Responsable $responsable, ?Talla $talla = null): void
    {
        $vigente = $this->precios->vigente($vendible, $desde, $talla);

        // Reimportar el mismo archivo no duplica precios.
        if ($vigente && $vigente->incluye_iva && (int) $vigente->talla_id === (int) $talla?->id
            && Centavos::desde($vigente->precio) === Centavos::desde($precio)) {
            return;
        }

        $this->precios->registrar($vendible, $precio, true, $desde, $responsable, 'IMPORTACION_MANUAL', talla: $talla);
    }

    private function monto(mixed $valor, string $campo): ?float
    {
        $texto = $this->texto($valor);

        if ($texto === null) {
            return null;
        }

        $normalizado = str_replace(['$', ' ', ','], ['', '', '.'], $texto);

        if (! is_numeric($normalizado) || (float) $normalizado < 0) {
            throw new InvalidArgumentException("{$campo} debe ser un número: \"{$texto}\".");
        }

        return (float) $normalizado;
    }

    private function textoDeTalla(mixed $valor): ?string
    {
        if (is_float($valor) && floor($valor) === $valor) {
            $valor = (int) $valor;
        }

        $texto = $this->texto($valor);

        return $texto === null ? null : strtoupper(str_replace(' ', '', $texto));
    }

    private function fechaDeCelda(mixed $valor): ?Carbon
    {
        if (is_numeric($valor)) {
            return Carbon::instance(FechaExcel::excelToDateTimeObject((float) $valor))->startOfDay();
        }

        return $this->fechaOpcional($valor, 'Fecha del conteo (B3)');
    }

    private function codigoModelo(Colegio $colegio, string $producto): string
    {
        return "{$colegio->codigo}-{$this->clave($producto)}";
    }

    /** "Pantalón de lana" → PANTALON_LANA (ver App\Support\Codigo). */
    private function clave(string $texto): string
    {
        return Codigo::segmento($texto);
    }
}
