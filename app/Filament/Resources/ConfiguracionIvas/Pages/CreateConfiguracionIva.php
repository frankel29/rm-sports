<?php

/*
 * Archivo: app/Filament/Resources/ConfiguracionIvas/Pages/CreateConfiguracionIva.php
 *
 * Página "Crear" de IVA (Configuración (solo administrador general)).
 * Qué hace: formulario estándar de Filament con el esquema de ConfiguracionIvaForm; sin
 * lógica propia.
 * Pasa por ConfiguracionIvaService::registrar(), que cierra el IVA anterior
 * (BUG-03 corregido).
 */

namespace App\Filament\Resources\ConfiguracionIvas\Pages;

use App\Domain\Catalogo\Services\ConfiguracionIvaService;
use App\Filament\Resources\ConfiguracionIvas\ConfiguracionIvaResource;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

class CreateConfiguracionIva extends CreateRecord
{
    protected static string $resource = ConfiguracionIvaResource::class;

    /**
     * Regla 9: pasa por el servicio, que cierra la vigencia anterior. Un
     * error de fecha se muestra como aviso.
     */
    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(ConfiguracionIvaService::class)->registrar((float) $data['porcentaje'], Carbon::parse($data['vigente_desde']));
        } catch (InvalidArgumentException $e) {
            Notification::make()->title('No se guardó')->body($e->getMessage())->danger()->send();

            throw new Halt;
        }
    }
}
