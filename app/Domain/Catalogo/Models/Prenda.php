<?php

namespace App\Domain\Catalogo\Models;

use App\Domain\Catalogo\Enums\CategoriaPrenda;
use App\Domain\Costeo\Models\TarifaManoObra;
use App\Support\Codigo;
use App\Support\Concerns\GeneraCodigo;
use App\Support\Concerns\SeBorraSoloSinUso;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Prenda extends Model
{
    use GeneraCodigo;
    use SeBorraSoloSinUso;

    protected $fillable = [
        'nombre',
        'categoria',
        'notas',
    ];

    /** "Saco de lana" → SACO_LANA. */
    public function codigoBase(): string
    {
        return Codigo::segmento($this->nombre);
    }

    protected function casts(): array
    {
        return [
            'categoria' => CategoriaPrenda::class,
        ];
    }

    public function modelos(): HasMany
    {
        return $this->hasMany(Modelo::class);
    }

    public function tarifasManoObra(): HasMany
    {
        return $this->hasMany(TarifaManoObra::class);
    }

    public function motivoParaNoBorrar(): ?string
    {
        return $this->modelos()->withoutGlobalScopes()->exists() || $this->tarifasManoObra()->withoutGlobalScopes()->exists()
            ? 'Este tipo de prenda ya se usa en productos o tarifas.'
            : null;
    }
}
