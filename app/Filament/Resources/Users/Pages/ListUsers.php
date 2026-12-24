<?php

/*
 * Archivo: app/Filament/Resources/Users/Pages/ListUsers.php
 *
 * Página "Usuarios": pestañas Activas, Pendientes (con contador) e Inactivas, y
 * botón "Nueva cuenta".
 */

namespace App\Filament\Resources\Users\Pages;

use App\Enums\EstadoCuenta;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListUsers extends ListRecords
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Nueva cuenta'),
        ];
    }

    public function getTabs(): array
    {
        $pendientes = User::query()->where('estado', EstadoCuenta::PENDIENTE)->count();

        return [
            'activas' => Tab::make('Activas')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('estado', EstadoCuenta::ACTIVA)),
            'pendientes' => Tab::make('Pendientes')
                ->badge($pendientes ?: null)
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('estado', EstadoCuenta::PENDIENTE)),
            'inactivas' => Tab::make('Inactivas')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('estado', EstadoCuenta::INACTIVA)),
        ];
    }
}
