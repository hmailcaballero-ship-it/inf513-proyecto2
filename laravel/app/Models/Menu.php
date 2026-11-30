<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Permission\Models\Permission;

class Menu extends Model
{
    protected $table = 'menus';

    public $timestamps = false;

    protected $fillable = ['nombre', 'pagina_id', 'icono', 'orden', 'permiso_id', 'padre_id', 'activo'];

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    public function pagina(): BelongsTo
    {
        return $this->belongsTo(Pagina::class);
    }

    public function permiso(): BelongsTo
    {
        return $this->belongsTo(Permission::class, 'permiso_id');
    }
}
