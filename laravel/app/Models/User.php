<?php

namespace App\Models;

use App\Notifications\RestablecerContrasena;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    /** Roles de Spatie. Cada usuario tiene exactamente uno. */
    public const ROLES = ['director', 'soporte_n1', 'soporte_n2', 'usuario'];

    protected $guard_name = 'web';

    protected $fillable = [
        'name',
        'email',
        'password',
        'perfil_id',
        'identificador_institucional',
        'activo',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'activo' => 'boolean',
        ];
    }

    /** El correo se guarda siempre en minúsculas (índice único sobre lower(email)). */
    protected function email(): Attribute
    {
        return Attribute::set(fn (string $valor) => mb_strtolower(trim($valor)));
    }

    public function perfil(): BelongsTo
    {
        return $this->belongsTo(Perfil::class);
    }

    public function codigosOtp(): HasMany
    {
        return $this->hasMany(CodigoOtp::class, 'usuario_id');
    }

    public function ticketsAsignados(): HasMany
    {
        return $this->hasMany(Ticket::class, 'responsable_id');
    }

    public function preferencia(): HasOne
    {
        return $this->hasOne(PreferenciaUsuario::class, 'usuario_id');
    }

    public function rol(): ?string
    {
        return $this->getRoleNames()->first();
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new RestablecerContrasena($token));
    }
}
