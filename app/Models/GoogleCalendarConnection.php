<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GoogleCalendarConnection extends Model
{
    public const MODE_CONFIRMED_ONLY = 'confirmed_only';

    public const MODE_CONFIRMED_AND_PENDING = 'confirmed_and_pending';

    protected $fillable = [
        'professional_id',
        'google_email',
        'access_token',
        'refresh_token',
        'token_expires_at',
        'calendar_id',
        'calendar_name',
        'available_calendars',
        'sync_enabled',
        'sync_mode',
        'block_all_day_events',
        'include_client_name',
        'sync_token',
        'webhook_channel_id',
        'webhook_resource_id',
        'webhook_token',
        'webhook_expires_at',
        'last_synced_at',
        'last_error',
    ];

    protected $hidden = [
        'access_token',
        'refresh_token',
        'webhook_token',
    ];

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'token_expires_at' => 'datetime',
            'available_calendars' => 'array',
            'sync_enabled' => 'boolean',
            'block_all_day_events' => 'boolean',
            'include_client_name' => 'boolean',
            'webhook_expires_at' => 'datetime',
            'last_synced_at' => 'datetime',
        ];
    }

    public function professional(): BelongsTo
    {
        return $this->belongsTo(User::class, 'professional_id')->withTrashed();
    }

    public function externalEvents(): HasMany
    {
        return $this->hasMany(ExternalCalendarEvent::class, 'connection_id');
    }

    public function eligibleStatuses(): array
    {
        if ($this->sync_mode === self::MODE_CONFIRMED_AND_PENDING) {
            return ['pending', 'confirmed'];
        }

        return ['confirmed'];
    }
}
