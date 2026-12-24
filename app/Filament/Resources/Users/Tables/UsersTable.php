<?php

/*
 * Archivo: app/Filament/Resources/Users/Tables/UsersTable.php
 *
 * Tabla de usuarios y sus acciones: Aprobar (con roles y línea), Rechazar
 * (borra la pendiente), Reenviar correo, Editar, Desactivar (cierra sus
 * sesiones) y Reactivar. No hay borrar.
 */

namespace App\Filament\Resources\Users\Tables;

use App\Enums\EstadoCuenta;
use App\Filament\Resources\Users\Schemas\UserForm;
use App\Models\User;
use App\Support\Cuentas\CuentaProtegida;
use App\Support\Cuentas\GestionCuentas;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Sin borrar: una cuenta que ya registró ventas o movimientos se desactiva.
 * Solo las pendientes (que nunca entraron) se rechazan y se borran.
 */
class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Nombre')
                    ->searchable(),
                TextColumn::make('email')
                    ->label('Correo')
                    ->searchable(),
                TextColumn::make('estado')
                    ->label('Estado')
                    ->badge(),
                TextColumn::make('roles')
                    ->label('Roles')
                    ->badge()
                    ->placeholder('Sin roles'),
                TextColumn::make('responsable.codigo')
                    ->label('Línea')
                    ->badge()
                    ->placeholder('Todas'),
                IconColumn::make('correo_confirmado')
                    ->label('Correo confirmado')
                    ->boolean()
                    ->getStateUsing(fn (User $record) => $record->hasVerifiedEmail()),
                TextColumn::make('created_at')
                    ->label('Creada')
                    ->since()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('name')
            ->recordActions([
                static::aprobar(),
                static::rechazar(),
                static::reenviarInvitacion(),
                EditAction::make()
                    ->visible(fn (User $record) => $record->estado !== EstadoCuenta::PENDIENTE),
                static::desactivar(),
                static::reactivar(),
            ]);
    }

    private static function aprobar(): Action
    {
        return Action::make('aprobar')
            ->label('Aprobar')
            ->icon(Heroicon::OutlinedCheck)
            ->color('success')
            ->visible(fn (User $record) => $record->estado === EstadoCuenta::PENDIENTE)
            ->modalHeading(fn (User $record) => "Aprobar a {$record->name}")
            ->modalDescription(fn (User $record) => $record->hasVerifiedEmail()
                ? "Correo: {$record->email}. Elige qué puede hacer."
                : "Correo: {$record->email}. Todavía no confirmó su correo: no se puede aprobar hasta que lo haga.")
            ->schema(UserForm::camposDeAcceso())
            ->modalSubmitActionLabel('Aprobar')
            ->action(fn (User $record, array $data) => static::intentar(
                fn () => app(GestionCuentas::class)->aprobar($record, $data['roles'], $data['responsable_id'] ?? null, auth()->user()),
                "{$record->name} ya puede entrar. Le avisamos por correo.",
            ));
    }

    private static function rechazar(): Action
    {
        return Action::make('rechazar')
            ->label('Rechazar')
            ->icon(Heroicon::OutlinedXMark)
            ->color('danger')
            ->visible(fn (User $record) => $record->estado === EstadoCuenta::PENDIENTE)
            ->requiresConfirmation()
            ->modalHeading(fn (User $record) => "¿Rechazar a {$record->name}?")
            ->modalDescription('La solicitud se borra. Si era un error, la persona puede volver a registrarse.')
            ->action(fn (User $record) => static::intentar(
                fn () => app(GestionCuentas::class)->rechazar($record),
                'Solicitud rechazada.',
            ));
    }

    private static function reenviarInvitacion(): Action
    {
        return Action::make('reenviarInvitacion')
            ->label('Reenviar correo')
            ->icon(Heroicon::OutlinedEnvelope)
            ->color('gray')
            ->tooltip('Vuelve a enviar el enlace para que elija su contraseña.')
            ->visible(fn (User $record) => $record->estaActiva() && $record->password === null)
            ->action(fn (User $record) => static::intentar(
                fn () => app(GestionCuentas::class)->reenviarInvitacion($record),
                "Le enviamos otra vez el enlace a {$record->email}.",
            ));
    }

    private static function desactivar(): Action
    {
        return Action::make('desactivar')
            ->label('Desactivar')
            ->icon(Heroicon::OutlinedNoSymbol)
            ->color('danger')
            ->visible(fn (User $record) => $record->estaActiva() && ! $record->is(auth()->user()))
            ->requiresConfirmation()
            ->modalHeading(fn (User $record) => "¿Desactivar a {$record->name}?")
            ->modalDescription('Ya no podrá entrar y se cierra su sesión en todos los equipos. Sus ventas y movimientos se conservan. Puedes reactivarla después.')
            ->modalSubmitActionLabel('Desactivar')
            ->action(fn (User $record) => static::intentar(
                fn () => app(GestionCuentas::class)->desactivar($record, auth()->user()),
                "{$record->name} ya no puede entrar.",
            ));
    }

    private static function reactivar(): Action
    {
        return Action::make('reactivar')
            ->label('Reactivar')
            ->icon(Heroicon::OutlinedArrowPath)
            ->color('success')
            ->visible(fn (User $record) => $record->estado === EstadoCuenta::INACTIVA)
            ->requiresConfirmation()
            ->action(fn (User $record) => static::intentar(
                fn () => app(GestionCuentas::class)->reactivar($record),
                "{$record->name} puede volver a entrar.",
            ));
    }

    private static function intentar(callable $paso, string $exito): void
    {
        try {
            $paso();
        } catch (CuentaProtegida $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            return;
        }

        Notification::make()->title($exito)->success()->send();
    }
}
