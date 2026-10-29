<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Enums\RolUsuario;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Password;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nombre')
                    ->required(),
                TextInput::make('email')
                    ->label('Correo')
                    ->email()
                    ->unique(ignoreRecord: true)
                    ->required(),
                TextInput::make('password')
                    ->label('Contraseña')
                    ->password()
                    ->revealable()
                    ->rule(Password::defaults())
                    ->required(fn (string $operation) => $operation === 'create')
                    ->dehydrated(fn ($state) => filled($state))
                    ->helperText('Mínimo 8 caracteres, con letras y números. Al editar, déjela en blanco para no cambiarla.'),
                Select::make('rol')
                    ->label('Rol')
                    ->options(RolUsuario::class)
                    ->default('VENDEDOR')
                    ->required(),
                Select::make('responsable_id')
                    ->label('Línea')
                    ->relationship('responsable', 'nombre')
                    ->placeholder('Todas (administrador general)')
                    ->helperText('Vacío = ve y administra todo. Con una línea asignada, solo ve y administra esa línea.'),
            ]);
    }
}
