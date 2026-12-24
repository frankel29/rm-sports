<?php

/*
 * Archivo: app/Filament/Resources/Users/Schemas/UserForm.php
 *
 * Formulario de usuario: nombre, correo, roles y línea. Roles y línea también
 * se usan al aprobar una pendiente. Línea vacía = administrador general.
 * Impide dejar al sistema sin administrador general activo.
 */

namespace App\Filament\Resources\Users\Schemas;

use App\Enums\RolUsuario;
use App\Models\User;
use Closure;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

/**
 * Sin contraseña: la elige cada persona con el enlace que le llega al
 * correo. Nadie ve ni escribe la contraseña de otro.
 */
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
                    ->required()
                    ->helperText('Con este correo entra. Al crear la cuenta le llega un enlace para elegir su contraseña.'),
                ...static::camposDeAcceso(),
            ]);
    }

    /**
     * Roles y línea: también se usan al aprobar una cuenta pendiente.
     *
     * @return array<int, CheckboxList|Select>
     */
    public static function camposDeAcceso(): array
    {
        return [
            CheckboxList::make('roles')
                ->label('Roles')
                ->options(RolUsuario::class)
                ->default([RolUsuario::VENDEDOR->value])
                ->required()
                ->minItems(1)
                ->descriptions([
                    RolUsuario::ADMIN->value => 'Todo el panel, y también vender.',
                    RolUsuario::VENDEDOR->value => 'La pantalla de venta.',
                    RolUsuario::TALLER->value => 'Registro de producción (todavía no disponible).',
                ])
                ->rule(fn (?User $record, Get $get) => static::reglaUltimoAdminGeneral($record, $get)),
            Select::make('responsable_id')
                ->label('Línea')
                ->relationship('responsable', 'nombre')
                ->placeholder('Todas (administrador general)')
                ->helperText('Vacío = ve y administra todo. Con una línea asignada, solo ve y administra esa línea.'),
        ];
    }

    /**
     * El mismo límite que protege el modelo (User::booted), como error en el
     * formulario en vez de una pantalla de error.
     */
    private static function reglaUltimoAdminGeneral(?User $record, Get $get): Closure
    {
        return function (string $attribute, mixed $roles, Closure $fail) use ($record, $get) {
            if (! $record?->esAdminGeneralActivo()) {
                return;
            }

            $sigueSiendo = in_array(RolUsuario::ADMIN->value, (array) $roles, true) && blank($get('responsable_id'));

            if (! $sigueSiendo && ! User::query()->adminGeneralActivo()->whereKeyNot($record->getKey())->exists()) {
                $fail('Debe quedar al menos un administrador general activo: esta cuenta tiene que seguir siendo administrador sin línea.');
            }
        };
    }
}
