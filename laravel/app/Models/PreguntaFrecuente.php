<?php

namespace App\Models;

use App\Support\TextoBusqueda;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PreguntaFrecuente extends Model
{
    protected $table = 'preguntas_frecuentes';

    protected $fillable = ['categoria_id', 'perfil_id', 'pregunta', 'respuesta', 'autor_id', 'activo'];

    protected $hidden = ['busqueda'];

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    public function scopeActivas(Builder $query): Builder
    {
        return $query->where('activo', true);
    }

    /** Preguntas generales (sin perfil) y las del perfil indicado. */
    public function scopeParaPerfil(Builder $query, ?int $perfilId): Builder
    {
        return $query->where(fn ($q) => $q->whereNull('perfil_id')->when($perfilId, fn ($q) => $q->orWhere('perfil_id', $perfilId)));
    }

    /** Búsqueda de texto completo en español, ordenada por relevancia. */
    public function scopeBuscarTexto(Builder $query, string $texto): Builder
    {
        $consulta = TextoBusqueda::tsquery($texto);
        if ($consulta === null) {
            return $query->whereRaw('false');
        }

        return $query->whereRaw("busqueda @@ to_tsquery('spanish', ?)", [$consulta])
            ->orderByRaw("ts_rank_cd(busqueda, to_tsquery('spanish', ?)) DESC", [$consulta]);
    }

    /** Respuestas del chatbot que usaron esta pregunta frecuente. */
    public function usosChatbot(): HasMany
    {
        return $this->hasMany(MensajeChatbot::class, 'faq_id');
    }

    public function categoria(): BelongsTo
    {
        return $this->belongsTo(Categoria::class);
    }

    public function perfil(): BelongsTo
    {
        return $this->belongsTo(Perfil::class);
    }

    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'autor_id');
    }
}
