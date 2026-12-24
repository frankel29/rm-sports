<?php

/*
 * Archivo: app/Filament/Auth/MiPerfil.php
 *
 * Pantalla "Mi perfil": cada persona cambia su nombre y su contraseña (pide la
 * actual). El correo lo cambia el administrador general; los dos pasos no se
 * apagan aquí.
 */

namespace App\Filament\Auth;

use Filament\Auth\Pages\EditProfile;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;

/**
 * Cada persona cambia su nombre y su contraseña (pidiendo la actual). El
 * correo lo cambia el administrador general; la verificación en dos pasos
 * depende del rol, no se apaga aquí.
 */
class MiPerfil extends EditProfile
{
    public static function getLabel(): string
    {
        return 'Mi perfil';
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                $this->getNameFormComponent(),
                $this->getPasswordFormComponent(),
                $this->getPasswordConfirmationFormComponent(),
                $this->getCurrentPasswordFormComponent(),
            ]);
    }

    public function getMultiFactorAuthenticationContentComponent(): ?Component
    {
        return null;
    }
}
