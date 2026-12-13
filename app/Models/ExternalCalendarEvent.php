<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

class ExternalCalendarEvent extends Model
{
    protected $fillable = [
        'professional_id',
        'connection_id',
        'google_event_id',
        'calendar_id',
        'title',
        'start_at',
        'end_at',
        'is_all_day',
        'transparency',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'start_at' => 'datetime',
            'end_at' => 'datetime',
            'is_all_day' => 'boolean',
        ];
    }

    public function professional(): BelongsTo
    {
        return $this->belongsTo(User::class, 'professional_id')->withTrashed();
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(GoogleCalendarConnection::class, 'connection_id');
    }

    /**
     * Busy Google events that should block this professional's bookable time.
     * Free (transparent) events, cancelled events, and all-day events (unless
     * the professional opted in) are excluded. Nothing is returned when sync is off.
     */
    public static function blockingQuery(int $professionalId): Builder
    {
        $connection = GoogleCalendarConnection::query()
            ->where('professional_id', $professionalId)
            ->first();

        if (! $connection || ! $connection->sync_enabled) {
            return static::query()->whereRaw('1 = 0');
        }

        return static::query()
            ->where('connection_id', $connection->id)
            ->where('status', '!=', 'cancelled')
            ->where(function (Builder $query) {
                $query->whereNull('transparency')
                    ->orWhere('transparency', '!=', 'transparent');
            })
            ->when(! $connection->block_all_day_events, fn (Builder $query) => $query->where('is_all_day', false));
    }

    public static function blockingOnDate(int $professionalId, string $dateStr): Collection
    {
        $dayStart = Carbon::parse($dateStr, config('app.timezone'))->startOfDay();
        $dayEnd = $dayStart->copy()->addDay();

        return static::blockingQuery($professionalId)
            ->where('start_at', '<', $dayEnd)
            ->where('end_at', '>', $dayStart)
            ->get();
    }

    public static function blockingBetween(int $professionalId, Carbon $rangeStart, Carbon $rangeEnd): Collection
    {
        return static::blockingQuery($professionalId)
            ->where('start_at', '<', $rangeEnd)
            ->where('end_at', '>', $rangeStart)
            ->orderBy('start_at')
            ->get();
    }

    /**
     * Minute-of-day range this event occupies on $dateStr, clipped to that day.
     * All-day events occupy the whole day. Returns null when the event misses the date.
     *
     * @return array{0: int, 1: int}|null
     */
    public function minuteRangeOnDate(string $dateStr): ?array
    {
        $tz = config('app.timezone');
        $dayStart = Carbon::parse($dateStr.' 00:00:00', $tz);
        $dayEnd = $dayStart->copy()->addDay();

        $start = $this->start_at?->copy()->timezone($tz);
        $end = $this->end_at?->copy()->timezone($tz);

        if (! $start || ! $end || $end->lte($dayStart) || $start->gte($dayEnd)) {
            return null;
        }

        if ($this->is_all_day) {
            return [0, 24 * 60];
        }

        $clipStart = $start->lt($dayStart) ? $dayStart->copy() : $start->copy();
        $clipEnd = $end->gt($dayEnd) ? $dayEnd->copy() : $end->copy();

        $startM = ((int) $clipStart->format('H')) * 60 + (int) $clipStart->format('i');
        $endM = $clipEnd->equalTo($dayEnd)
            ? 24 * 60
            : ((int) $clipEnd->format('H')) * 60 + (int) $clipEnd->format('i');

        if ($endM <= $startM) {
            return null;
        }

        return [$startM, $endM];
    }

    /**
     * Read-only calendar payload for the professional. Customers never receive this.
     *
     * @return array<string, mixed>
     */
    public function toCalendarEvent(): array
    {
        $tz = config('app.timezone');
        $start = $this->start_at->copy()->timezone($tz);
        $end = $this->end_at->copy()->timezone($tz);
        $label = filled($this->title)
            ? 'Google Calendar — '.$this->title
            : 'Google Calendar — Busy';

        $payload = [
            'id' => 'google-'.$this->id,
            'title' => $label,
            'backgroundColor' => '#6d28d9',
            'borderColor' => '#6d28d9',
            'color' => '#6d28d9',
            'textColor' => '#ffffff',
            'editable' => false,
            'startEditable' => false,
            'durationEditable' => false,
            'extendedProps' => [
                'source' => 'google_calendar',
                'read_only' => true,
                'bookable' => false,
                'google_event' => true,
                'time' => $start->format('H:i'),
                'date' => $start->toDateString(),
                'duration_minutes' => max(1, (int) $start->diffInMinutes($end, true)),
                'service_title' => 'Google Calendar',
                'client_name' => $label,
                'client_email' => '',
                'client_phone' => '',
            ],
        ];

        if ($this->is_all_day) {
            $payload['allDay'] = true;
            $payload['start'] = $start->toDateString();
            $payload['end'] = $end->toDateString();
        } else {
            $payload['start'] = $start->format('Y-m-d\TH:i:s');
            $payload['end'] = $end->format('Y-m-d\TH:i:s');
        }

        return $payload;
    }
}
