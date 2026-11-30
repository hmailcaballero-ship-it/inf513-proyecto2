<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MensajeChatbot extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'mensajes_chatbot';

    protected $fillable = ['conversacion_id', 'emisor', 'contenido', 'faq_id'];

    public function faq(): BelongsTo
    {
        return $this->belongsTo(PreguntaFrecuente::class, 'faq_id');
    }
}
