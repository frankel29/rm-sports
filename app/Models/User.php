<?php

/*
 * Archivo: app/Models/User.php
 *
 * Usuario del sistema. Tabla: users.
 * Qué hace: roles (varios), estado de la cuenta y línea de negocio
 * (responsable_id). Sin línea + ADMIN = administrador general (ve todo, tiene
 * verificación en dos pasos y gestiona usuarios); con línea = solo ve y edita
 * su línea. Decide a qué panel entra (canAccessPanel) y protege que siempre
 * quede al menos un administrador general activo.
 */

namespace App\Models;

use App\Domain\Catalogo\Models\Responsable;
use App\Enums\EstadoCuenta;
use App\Enums\RolUsuario;
use App\Support\Cuentas\CuentaProtegida;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\Email\Contracts\HasEmailAuthentication;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'roles', 'responsable_id'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, HasEmailAuthentication
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'aprobado_en' => 'datetime',
            'desactivado_en' => 'datetime',
            'password' => 'hashed',
            'estado' => EstadoCuenta::class,
            'roles' => AsEnumCollection::of(RolUsuario::class),
        ];
    }

    protected static function booted(): void
    {
        // Debe quedar siempre un administrador general activo: si no, nadie
        // podría aprobar cuentas ni administrar sin entrar al servidor.
        static::updating(function (User $user) {
            $antes = (new static)->setRawAttributes($user->getRawOriginal());

            if ($antes->esAdminGeneralActivo() && ! $user->esAdminGeneralActivo()) {
                static::impedirSiEsElUltimoAdminGeneral($user);
            }
        });

        static::deleting(function (User $user) {
            if ($user->esAdminGeneralActivo()) {
                static::impedirSiEsElUltimoAdminGeneral($user);
            }
        });
    }

    private static function impedirSiEsElUltimoAdminGeneral(User $user): void
    {
        $otros = static::query()->adminGeneralActivo()->whereKeyNot($user->getKey())->exists();

        if (! $otros) {
            throw new CuentaProtegida('Debe quedar al menos un administrador general activo.');
        }
    }

    /**
     * El backoffice es solo para administradores. La pantalla de venta es
     * para vendedores y administradores. TALLER usará el registro de lotes,
     * que todavía no existe. Solo una cuenta activa entra a cualquiera.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        if (! $this->estaActiva()) {
            return false;
        }

        return match ($panel->getId()) {
            'vender' => $this->puedeVender(),
            default => $this->esAdmin(),
        };
    }

    public function responsable(): BelongsTo
    {
        return $this->belongsTo(Responsable::class);
    }

    public function aprobadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'aprobado_por');
    }

    /**
     * @param  Builder<User>  $query
     */
    public function scopeAdminGeneralActivo(Builder $query): void
    {
        $query->where('estado', EstadoCuenta::ACTIVA)
            ->whereNull('responsable_id')
            ->whereJsonContains('roles', RolUsuario::ADMIN->value);
    }

    public function estaActiva(): bool
    {
        return $this->estado === EstadoCuenta::ACTIVA;
    }

    public function tieneRol(RolUsuario $rol): bool
    {
        return (bool) $this->roles?->contains($rol);
    }

    /**
     * Vendedores y administradores usan la pantalla de venta.
     */
    public function puedeVender(): bool
    {
        return $this->esAdmin() || $this->tieneRol(RolUsuario::VENDEDOR);
    }

    public function esAdmin(): bool
    {
        return $this->tieneRol(RolUsuario::ADMIN);
    }

    /**
     * Administrador general: ve y edita todo, sin línea de negocio asignada.
     * Un admin de línea (RM o GL) es ADMIN pero no es "general".
     */
    public function esAdminGeneral(): bool
    {
        return $this->esAdmin() && $this->responsable_id === null;
    }

    public function esAdminGeneralActivo(): bool
    {
        return $this->estaActiva() && $this->esAdminGeneral();
    }

    /**
     * Segundo paso al entrar (código por correo): obligatorio para el
     * administrador general, que tiene el control de todo. No se apaga
     * desde la pantalla; solo desde el servidor (config/cuentas.php).
     */
    public function hasEmailAuthentication(): bool
    {
        return config('cuentas.dos_pasos_admin_general') && $this->esAdminGeneral();
    }

    public function toggleEmailAuthentication(bool $condition): void
    {
        // Lo decide el rol (ver hasEmailAuthentication), no la persona.
    }
}
