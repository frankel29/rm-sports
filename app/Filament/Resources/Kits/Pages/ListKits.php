<?php

/*
 * Archivo: app/Filament/Resources/Kits/Pages/ListKits.php
 *
 * Lista antigua de conjuntos: redirige siempre a la pantalla Conjuntos.
 */

namespace App\Filament\Resources\Kits\Pages;

use App\Filament\Pages\Conjuntos;
use App\Filament\Resources\Kits\KitResource;
use Filament\Resources\Pages\ListRecords;

/**
 * La lista de conjuntos es la pantalla Conjuntos (ambos tipos juntos).
 */
class ListKits extends ListRecords
{
    protected static string $resource = KitResource::class;

    public function mount(): void
    {
        $this->redirect(Conjuntos::getUrl());
    }
}
