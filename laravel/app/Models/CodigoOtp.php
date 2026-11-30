<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CodigoOtp extends Model
{
    protected $table = 'codigos_otp';

    public const UPDATED_AT = null;

    protected $fillable = ['usuario_id', 'proposito', 'codigo_hash', 'fecha_expiracion', 'fecha_uso', 'intentos'];

    protected $hidden = ['codigo_hash'];

    protected function casts(): array
    {
        return [
            'fecha_expiracion' => 'datetime',
            'fecha_uso' => 'datetime',
            'intentos' => 'integer',
        ];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
