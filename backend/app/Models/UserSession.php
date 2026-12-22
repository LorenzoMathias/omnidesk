<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laravel\Passport\Passport;

class UserSession extends Model
{
    use HasUuids;

    protected $fillable = [
        'user_id',
        'family_id',
        'client_id',
        'current_access_token_id',
        'current_refresh_token_id',
        'device_name',
        'user_agent',
        'ip_address',
        'last_active_at',
        'revoked_at',
    ];

    protected function casts(): array
    {
        return [
            'last_active_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function accessToken(): BelongsTo
    {
        return $this->belongsTo(Passport::tokenModel(), 'current_access_token_id', 'id');
    }

    public function refreshToken(): BelongsTo
    {
        return $this->belongsTo(Passport::refreshTokenModel(), 'current_refresh_token_id', 'id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query
            ->whereNull('revoked_at')
            ->whereHas('accessToken', function (Builder $tokenQuery): void {
                $tokenQuery->where('revoked', false);
            });
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }
}
