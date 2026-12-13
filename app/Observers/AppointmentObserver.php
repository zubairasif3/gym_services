<?php

namespace App\Observers;

use App\Models\Appointment;
use App\Services\GoogleCalendar\GoogleCalendarSyncService;
use Illuminate\Support\Facades\Log;

class AppointmentObserver
{
    public function __construct(protected GoogleCalendarSyncService $sync) {}

    public function created(Appointment $appointment): void
    {
        $this->syncSafely($appointment);
    }

    public function updated(Appointment $appointment): void
    {
        $this->syncSafely($appointment);
    }

    public function deleted(Appointment $appointment): void
    {
        try {
            $this->sync->deleteRemoteEvent($appointment);
        } catch (\Throwable $e) {
            Log::error('Google Calendar delete sync failed', [
                'appointment_id' => $appointment->id,
                'message' => $e->getMessage(),
            ]);
        }
    }

    protected function syncSafely(Appointment $appointment): void
    {
        try {
            $this->sync->syncAppointment($appointment);
        } catch (\Throwable $e) {
            Log::error('Google Calendar appointment sync failed', [
                'appointment_id' => $appointment->id,
                'message' => $e->getMessage(),
            ]);
        }
    }
}
