<?php

/*
 * Archivo: app/Filament/Pages/Conjuntos.php
 *
 * Pantalla "Conjuntos" (menú principal).
 * Qué hace: lista por colegio los dos tipos de conjunto:
 *  - en una funda (exterior, terno caqui): un producto con partes; se abre en
 *    la edición del producto;
 *  - en fundas separadas (interior, terno jean): un Kit.
 * Carga sin filtro de línea para ver todas las piezas y luego deja los de la
 * línea del usuario más los de la otra línea que llevan alguna pieza suya
 * (esos se ven pero no se abren). "Nuevo conjunto" crea uno en una funda
 * eligiendo producto y piezas, o lleva al formulario de Kit.
 * Los exteriores también aparecen en Productos (BUG-01 corregido); aquí se
 * arman sus piezas. Los conjuntos en una funda muestran cuántos precios
 * faltan (BUG-11).
 */

namespace App\Filament\Pages;

use App\Domain\Catalogo\Models\Colegio;
use App\Domain\Catalogo\Models\Kit;
use App\Domain\Catalogo\Models\KitComponente;
use App\Domain\Catalogo\Models\Modelo;
use App\Domain\Catalogo\Models\ModeloParte;
use App\Filament\Resources\Kits\KitResource;
use App\Filament\Resources\Modelos\ModeloResource;
use App\Filament\Resources\Modelos\Tables\ModelosTable;
use App\Support\AlcanceResponsable;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;

/**
 * Todos los conjuntos en un solo lugar, en palabras de la familia. Hay dos
 * tipos, según cómo se guardan:
 *
 * - En una funda (exterior, terno caqui): se cuenta el conjunto completo.
 *   Por dentro es un producto con partes (modelo_partes).
 * - En fundas separadas (interior, terno jean): se cuenta cada pieza y el
 *   conjunto no tiene inventario propio. Por dentro es un Kit.
 */
class Conjuntos extends Page
{
    protected string $view = 'filament.pages.conjuntos';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $navigationLabel = 'Conjuntos';

    protected static ?string $title = 'Conjuntos';

    protected static ?int $navigationSort = 2;

    protected Width|string|null $maxContentWidth = Width::ThreeExtraLarge;

    /** Colegio elegido arriba; null = todos. */
    public ?int $colegioId = null;

    public function elegirColegio(?int $colegioId): void
    {
        $this->colegioId = $colegioId;
    }

    /**
     * Todos los conjuntos que le tocan al usuario, sin filtrar por colegio.
     *
     * Un conjunto puede mezclar líneas (el interior de RM trae las medias de
     * GL). Se cargan sin el filtro por línea para que siempre se vean todas
     * sus piezas, y después se dejan los de la línea del usuario más los de
     * la otra línea que llevan alguna pieza suya. Esos últimos se ven pero
     * no se abren: los edita la línea dueña.
     *
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function conjuntos(): Collection
    {
        $miLinea = AlcanceResponsable::activo() ? AlcanceResponsable::idActual() : null;
        $esMio = fn (?int $responsableId) => $miLinea === null || $responsableId === null || $responsableId === $miLinea;

        return AlcanceResponsable::ignorar(function () use ($esMio) {
            $enUnaFunda = Modelo::query()
                ->has('partes')
                ->with(['colegio', 'prenda', 'responsable', 'partes.parte.prenda'])
                ->withCount(['skus as tallas_sin_precio' => fn ($skus) => ModelosTable::sinPrecioVigente($skus)])
                ->get()
                ->filter(fn (Modelo $modelo) => $esMio($modelo->responsable_id)
                    || $modelo->partes->contains(fn (ModeloParte $p) => $esMio($p->parte->responsable_id)))
                ->map(fn (Modelo $modelo) => [
                    'colegio_id' => $modelo->colegio_id,
                    'colegio' => $modelo->colegio->nombre,
                    'nombre' => $modelo->prenda->nombre,
                    'linea' => $modelo->responsable?->codigo,
                    'en_una_funda' => true,
                    'piezas' => $modelo->partes->map(fn (ModeloParte $p) => mb_strtolower($p->parte->prenda->nombre))->join(' + '),
                    'url' => $esMio($modelo->responsable_id) ? ModeloResource::getUrl('edit', ['record' => $modelo]).'?relation=1' : null,
                    'activo' => $modelo->activo,
                    'sin_precio' => (int) $modelo->tallas_sin_precio,
                ]);

            $enFundasSeparadas = Kit::query()
                ->with(['colegio', 'responsable', 'componentes.modelo.prenda'])
                ->get()
                ->filter(fn (Kit $kit) => $esMio($kit->responsable_id)
                    || $kit->componentes->contains(fn (KitComponente $c) => $esMio($c->modelo->responsable_id)))
                ->map(fn (Kit $kit) => [
                    'colegio_id' => $kit->colegio_id,
                    'colegio' => $kit->colegio?->nombre ?? 'Sin colegio',
                    'nombre' => $kit->colegio ? trim(str_ireplace($kit->colegio->nombre, '', $kit->nombre)) ?: $kit->nombre : $kit->nombre,
                    'linea' => $kit->responsable?->codigo,
                    'en_una_funda' => false,
                    'piezas' => $kit->componentes->map(fn (KitComponente $c) => mb_strtolower($c->modelo->prenda->nombre))->join(' + '),
                    'url' => $esMio($kit->responsable_id) ? KitResource::getUrl('edit', ['record' => $kit]) : null,
                    'activo' => $kit->activo,
                    // Sin precio propio cuesta la suma de sus piezas: no se marca aquí.
                    'sin_precio' => 0,
                ]);

            return $enUnaFunda->concat($enFundasSeparadas)->values();
        });
    }

    /**
     * Colegios con conjuntos, para el filtro (id => nombre).
     *
     * @return Collection<int, string>
     */
    #[Computed]
    public function colegios(): Collection
    {
        return $this->conjuntos
            ->whereNotNull('colegio_id')
            ->pluck('colegio', 'colegio_id')
            ->sort();
    }

    /**
     * Por colegio: [colegio => [[nombre, linea, en_una_funda, piezas, url, activo]]].
     *
     * @return Collection<string, Collection<int, array<string, mixed>>>
     */
    #[Computed]
    public function porColegio(): Collection
    {
        return $this->conjuntos
            ->when($this->colegioId, fn (Collection $c) => $c->where('colegio_id', $this->colegioId))
            ->sortBy(fn ($c) => [$c['colegio'], $c['nombre']])
            ->groupBy('colegio');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('nuevo')
                ->label('Nuevo conjunto')
                ->icon(Heroicon::OutlinedPlus)
                ->modalHeading('Nuevo conjunto')
                ->modalSubmitActionLabel('Continuar')
                ->schema([
                    Radio::make('como')
                        ->label('¿Se guarda todo en una sola funda?')
                        ->options([
                            'una' => 'Sí, todo va en una funda (como el exterior)',
                            'separadas' => 'No, cada pieza tiene su funda (como el interior)',
                        ])
                        ->required()
                        ->live(),
                    Select::make('colegio_id')
                        ->label('Colegio')
                        ->options(fn () => Colegio::query()->orderBy('nombre')->pluck('nombre', 'id'))
                        ->searchable()
                        ->visible(fn (Get $get) => $get('como') === 'una')
                        ->required(fn (Get $get) => $get('como') === 'una')
                        ->live(),
                    Select::make('modelo_id')
                        ->label('¿Cuál es el conjunto?')
                        ->helperText('El producto que se guarda en la funda, con su precio de la hoja (ej. Exterior). Si no existe, créalo primero en Productos.')
                        ->options(fn (Get $get) => $this->productosDe($get('colegio_id'))->except($this->partesUsadas()))
                        ->visible(fn (Get $get) => $get('como') === 'una')
                        ->required(fn (Get $get) => $get('como') === 'una')
                        ->live(),
                    Select::make('partes')
                        ->label('¿Qué piezas trae?')
                        ->helperText('Cada pieza es un producto con su precio cuando se vende sola (ej. Chompa y Pantalón).')
                        ->multiple()
                        ->options(fn (Get $get) => $this->productosDe($get('colegio_id'))
                            ->except([(int) $get('modelo_id'), ...$this->conPartes()]))
                        ->visible(fn (Get $get) => $get('como') === 'una')
                        ->required(fn (Get $get) => $get('como') === 'una')
                        ->minItems(2),
                ])
                ->action(function (array $data) {
                    if ($data['como'] === 'separadas') {
                        return redirect(KitResource::getUrl('create'));
                    }

                    DB::transaction(function () use ($data) {
                        $conjunto = Modelo::query()->findOrFail($data['modelo_id']);

                        foreach ($data['partes'] as $parteId) {
                            $conjunto->partes()->firstOrCreate(['parte_modelo_id' => (int) $parteId]);
                        }
                    });

                    Notification::make()->title('Conjunto guardado')->success()->send();
                    unset($this->conjuntos, $this->colegios, $this->porColegio);

                    return null;
                }),
        ];
    }

    /**
     * Productos del colegio que puede ver el usuario (id => nombre).
     *
     * @return Collection<int, string>
     */
    private function productosDe(mixed $colegioId): Collection
    {
        if (! $colegioId) {
            return collect();
        }

        return Modelo::query()
            ->with('prenda')
            ->where('colegio_id', $colegioId)
            ->get()
            ->mapWithKeys(fn (Modelo $m) => [$m->id => $m->prenda->nombre])
            ->sort();
    }

    /**
     * Productos que ya son pieza de otro conjunto en una funda: no pueden ser
     * a la vez el conjunto.
     *
     * @return array<int, int>
     */
    private function partesUsadas(): array
    {
        return ModeloParte::query()->pluck('parte_modelo_id')->all();
    }

    /**
     * Productos que ya son un conjunto en una funda: no pueden ser pieza.
     *
     * @return array<int, int>
     */
    private function conPartes(): array
    {
        return ModeloParte::query()->distinct()->pluck('modelo_id')->all();
    }
}
