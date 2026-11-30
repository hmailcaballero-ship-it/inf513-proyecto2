<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ConversacionChatbot extends Model
{
    protected $table = 'conversaciones_chatbot';

    public $timestamps = false;

    protected $fillable = ['usuario_id', 'perfil_id', 'ticket_id', 'sesion_hash', 'borrador', 'resultado', 'fecha_inicio', 'fecha_fin'];

    protected $hidden = ['sesion_hash'];

    protected function casts(): array
    {
        return ['borrador' => 'array', 'fecha_inicio' => 'datetime', 'fecha_fin' => 'datetime'];
    }

    public function mensajes(): HasMany
    {
        return $this->hasMany(MensajeChatbot::class, 'conversacion_id')->orderBy('created_at')->orderBy('id');
    }
}
