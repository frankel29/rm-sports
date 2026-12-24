<?php

/*
 * Archivo: app/Filament/Resources/Prendas/Schemas/PrendaForm.php
 *
 * Formulario de tipo de prenda: nombre, categoría y notas. El código sale del
 * nombre (SACO_LANA).
 * BUG-10 (2026-12-23): campoNombre() no deja repetidos ni el colegio dentro del nombre.
 */

namespace App\Filament\Resources\Prendas\Schemas;

use App\Domain\Catalogo\Enums\CategoriaPrenda;
use App\Domain\Catalogo\Models\Prenda;
use App\Domain\Catalogo\Services\NombresCatalogo;
use App\Filament\Forms\CampoCodigo;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class PrendaForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                CampoCodigo::make(),
                self::campoNombre(),
                Select::make('categoria')
                    ->label('Categoría')
                    ->options(CategoriaPrenda::class)
                    ->required(),
                Textarea::make('notas')
                    ->label('Notas')
                    ->columnSpanFull(),
            ]);
    }

    /**
     * BUG-10: sin repetidos ("Chompa_deportiva" = "chompa deportiva") y sin el
     * colegio dentro ("Saco del Hermano Miguel" → "Saco"). También lo usa el
     * "+" de tipo de prenda en el formulario de producto.
     */
    public static function campoNombre(): TextInput
    {
        return TextInput::make('nombre')
            ->label('Nombre')
            ->placeholder('Saco, Chompa deportiva, Pantalón de tela…')
            ->helperText('Solo la prenda, sin el colegio: el colegio y el color se eligen en el producto.')
            ->required()
            ->rule(fn (mixed $record): Closure => function (string $attribute, $value, Closure $fail) use ($record) {
                // REV-06: un tipo de prenda antiguo se puede guardar si no se cambia el nombre.
                if ($record instanceof Prenda && $record->exists
                    && NombresCatalogo::normalizar($record->getOriginal('nombre')) === NombresCatalogo::normalizar($value)) {
                    return;
                }

                $existente = NombresCatalogo::prendaRepetida($value, $record instanceof Prenda ? $record->getKey() : null);

                if ($existente) {
                    $fail("Ya existe: {$existente->nombre}. Elígelo de la lista en vez de crearlo otra vez.");

                    return;
                }

                if ($colegio = NombresCatalogo::colegioDentroDePrenda($value)) {
                    $fail("No pongas el colegio ({$colegio->nombre}) en el tipo de prenda: escribe solo la prenda. El colegio se elige en el producto.");
                }
            });
    }
}
