<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Appointment extends Model
{
    protected $fillable = [
        'service_id',
        'client_id',
        'professional_id',
        'appointment_date',
        'appointment_time',
        'duration_minutes',
        'status',
        'client_name',
        'client_surname',
        'client_email',
        'client_phone',
        'client_date_of_birth',
        'cancellation_reason',
        'cancelled_by',
        'cancelled_at',
        'reminder_sent_at',
        'is_external',
        'external_color',
        'google_event_id',
        'google_calendar_id',
    ];

    protected $casts = [
        'appointment_date' => 'date',
        'appointment_time' => 'datetime:H:i',
        'duration_minutes' => 'integer',
        'client_date_of_birth' => 'date',
        'cancelled_at' => 'datetime',
        'reminder_sent_at' => 'datetime',
        'is_external' => 'boolean',
    ];

    /**
     * Get the service this appointment belongs to
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /**
     * Get the client (user) for this appointment.
     * withTrashed so historical admin/other-party views survive soft-deleted users.
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(User::class, 'client_id')->withTrashed();
    }

    /**
     * Get the professional (user) for this appointment.
     * withTrashed so historical views survive soft-deleted professionals.
     */
    public function professional(): BelongsTo
    {
        return $this->belongsTo(User::class, 'professional_id')->withTrashed();
    }

    /**
     * Whether two minute-ranges overlap (adjacent boundaries do not overlap).
     */
    public static function rangesOverlap(int $startA, int $endA, int $startB, int $endB): bool
    {
        return $startA < $endB && $endA > $startB;
    }

    /**
     * True if an active appointment for this professional overlaps the proposed slot
     * across any of their services (ignores cancelled/rejected).
     *
     * @param  \Illuminate\Support\Collection<int, self>|null  $existing
     */
    public static function professionalHasOverlap(
        int $professionalId,
        string $dateStr,
        int $startMinutes,
        int $endMinutes,
        ?int $ignoreAppointmentId = null,
        $existing = null
    ): bool {
        $appointments = $existing ?? static::where('professional_id', $professionalId)
            ->whereDate('appointment_date', $dateStr)
            ->whereIn('status', ['pending', 'confirmed'])
            ->when($ignoreAppointmentId, fn ($q) => $q->where('id', '!=', $ignoreAppointmentId))
            ->get();

        foreach ($appointments as $apt) {
            if ($ignoreAppointmentId && (int) $apt->id === (int) $ignoreAppointmentId) {
                continue;
            }
            $dur = (int) ($apt->duration_minutes ?? 30);
            $exStartM = (int) $apt->appointment_time->format('H') * 60 + (int) $apt->appointment_time->format('i');
            $exEndM = $exStartM + $dur;
            if (static::rangesOverlap($startMinutes, $endMinutes, $exStartM, $exEndM)) {
                return true;
            }
        }

        foreach (ExternalCalendarEvent::blockingOnDate($professionalId, $dateStr) as $event) {
            $range = $event->minuteRangeOnDate($dateStr);
            if ($range && static::rangesOverlap($startMinutes, $endMinutes, $range[0], $range[1])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get reminders for this appointment
     */
    public function reminders(): HasMany
    {
        return $this->hasMany(AppointmentReminder::class);
    }

    /**
     * Scope to get pending appointments
     */
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    /**
     * Scope to get confirmed appointments
     */
    public function scopeConfirmed($query)
    {
        return $query->where('status', 'confirmed');
    }

    /**
     * Scope to get cancelled appointments
     */
    public function scopeCancelled($query)
    {
        return $query->where('status', 'cancelled');
    }

    /**
     * Scope to get upcoming appointments
     */
    public function scopeUpcoming($query)
    {
        return $query->whereDate('appointment_date', '>=', now()->toDateString())
            ->where('status', '!=', 'cancelled')
            ->where('status', '!=', 'completed');
    }

    /**
     * Scope to get external appointments
     */
    public function scopeExternal($query)
    {
        return $query->where('is_external', true);
    }

    /**
     * Scope to get platform appointments (non-external)
     */
    public function scopePlatform($query)
    {
        return $query->where('is_external', false);
    }

    /**
     * Check if appointment can be cancelled (24 hours before)
     */
    public function canBeCancelled(): bool
    {
        $appointmentDateTime = Carbon::parse($this->appointment_date->format('Y-m-d').' '.$this->appointment_time->format('H:i:s'));
        $hoursUntilAppointment = now()->diffInHours($appointmentDateTime, false);

        return $hoursUntilAppointment >= 24;
    }

    /**
     * Get appointment datetime as Carbon instance
     */
    public function getAppointmentDateTimeAttribute(): Carbon
    {
        return Carbon::parse($this->appointment_date->format('Y-m-d').' '.$this->appointment_time->format('H:i:s'));
    }

    /**
     * Check if reminder should be sent (24 hours before)
     */
    public function shouldSendReminder(): bool
    {
        $appointmentDateTime = $this->appointment_datetime;
        $hoursUntilAppointment = now()->diffInHours($appointmentDateTime, false);

        return $hoursUntilAppointment >= 23 && $hoursUntilAppointment <= 25;
    }
}
