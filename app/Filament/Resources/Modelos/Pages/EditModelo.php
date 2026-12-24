<?php

/*
 * Archivo: app/Filament/Resources/Modelos/Pages/EditModelo.php
 *
 * Página "Editar producto": botones Precios, Conteo inicial y Borrar; al guardar
 * agrega las tallas nuevas si se amplió el rango. Si es un conjunto en una
 * funda (exterior), la miga de pan vuelve a Conjuntos.
 */

namespace App\Filament\Resources\Modelos\Pages;

use App\Domain\Catalogo\Services\SkuGeneratorService;
use App\Filament\Pages\Conjuntos;
use App\Filament\Resources\Modelos\ModeloResource;
use App\Filament\Resources\Modelos\Tables\ModelosTable;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditModelo extends EditRecord
{
    protected static string $resource = ModeloResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ModelosTable::accionPrecios(),
            ModelosTable::accionConteoInicial(),
            DeleteAction::make(),
        ];
    }

    /**
     * Un conjunto en una funda (exterior) se abre desde Conjuntos: el camino
     * de vuelta lleva allí, no a Productos.
     *
     * @return array<string, string>
     */
    public function getBreadcrumbs(): array
    {
        if (! $this->record->partes()->exists()) {
            return parent::getBreadcrumbs();
        }

        return [Conjuntos::getUrl() => 'Conjuntos', $this->getBreadcrumb()];
    }

    protected function afterSave(): void
    {
        $nuevos = app(SkuGeneratorService::class)->sincronizarRango($this->record);

        if ($nuevos > 0) {
            Notification::make()->title("Se agregaron {$nuevos} talla(s) nuevas")->success()->send();
        }
    }
}
