<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class User extends Authenticatable
{
    use Notifiable;

    protected $fillable = [
        'salon_id', 'name', 'email', 'phone', 'password', 'role', 'is_active'
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
            'email_verified_at' => 'datetime',
        ];
    }

    public function salon(): BelongsTo
    {
        return $this->belongsTo(Salon::class);
    }

    public function salons(): BelongsToMany
    {
        return $this->belongsToMany(Salon::class)
            ->withPivot(['role', 'is_active'])
            ->withTimestamps();
    }

    public function isPlatformAdmin(): bool
    {
        return $this->role === 'platform_admin';
    }

    public function hasActiveSalonMembership(int $salonId): bool
    {
        return $this->salons()
            ->where('salons.id', $salonId)
            ->wherePivot('is_active', true)
            ->where('salons.status', 'active')
            ->exists();
    }
}
