<?php

/*
 * Archivo: app/Filament/Resources/TarifaManoObras/Pages/CreateTarifaManoObra.php
 *
 * Página "Crear" de Tarifas de mano de obra (Costos).
 * Qué hace: formulario estándar de Filament con el esquema de TarifaManoObraForm; sin
 * lógica propia.
 * Pasa por TarifaManoObraService::registrar(), que cierra la tarifa anterior
 * (BUG-03 corregido).
 */

namespace App\Filament\Resources\TarifaManoObras\Pages;

use App\Domain\Costeo\Services\TarifaManoObraService;
use App\Filament\Resources\TarifaManoObras\TarifaManoObraResource;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

class CreateTarifaManoObra extends CreateRecord
{
    protected static string $resource = TarifaManoObraResource::class;

    /**
     * Regla 9: pasa por el servicio, que cierra la vigencia anterior. Un
     * error de fecha se muestra como aviso.
     */
    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(TarifaManoObraService::class)->registrar(collect($data)->except('vigente_desde')->all(), Carbon::parse($data['vigente_desde']));
        } catch (InvalidArgumentException $e) {
            Notification::make()->title('No se guardó')->body($e->getMessage())->danger()->send();

            throw new Halt;
        }
    }
}
