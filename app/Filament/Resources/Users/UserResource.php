<?php

/*
 * Archivo: app/Filament/Resources/Users/UserResource.php
 *
 * Recurso Filament "Usuarios" (Configuración). Solo el administrador general
 * entra; el menú muestra cuántas cuentas esperan aprobación.
 */

namespace App\Filament\Resources\Users;

use App\Enums\EstadoCuenta;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\Schemas\UserForm;
use App\Filament\Resources\Users\Tables\UsersTable;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $recordTitleAttribute = 'name';

    protected static UnitEnum|string|null $navigationGroup = 'Configuración';

    protected static ?string $modelLabel = 'usuario';

    protected static ?string $pluralModelLabel = 'usuarios';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->esAdminGeneral();
    }

    /**
     * Cuántas cuentas esperan aprobación (solo las que ya confirmaron el correo).
     */
    public static function getNavigationBadge(): ?string
    {
        $pendientes = User::query()->where('estado', EstadoCuenta::PENDIENTE)->whereNotNull('email_verified_at')->count();

        return $pendientes ? (string) $pendientes : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function form(Schema $schema): Schema
    {
        return UserForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return UsersTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
