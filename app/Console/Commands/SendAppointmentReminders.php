<?php

namespace App\Console\Commands;

use App\Models\Appointment;
use App\Models\AppointmentReminder;
use App\Notifications\AppointmentReminder as AppointmentReminderNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SendAppointmentReminders extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'appointments:send-reminders';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Send appointment reminders 24 hours before scheduled appointments';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('Checking for appointments that need reminders...');

        // Get appointments that are 24 hours away (within 23-25 hour window) — Europe/Rome via app timezone.
        $now = now();
        $targetStart = $now->copy()->addHours(23);
        $targetEnd = $now->copy()->addHours(25);

        $appointments = Appointment::confirmed()
            ->whereNull('reminder_sent_at')
            ->whereDate('appointment_date', '>=', $targetStart->toDateString())
            ->whereDate('appointment_date', '<=', $targetEnd->toDateString())
            ->get()
            ->filter(function ($appointment) {
                return $appointment->shouldSendReminder();
            });

        $sentCount = 0;

        foreach ($appointments as $appointment) {
            // Idempotent: skip if reminder_sent_at already set or email reminder row exists.
            if ($appointment->reminder_sent_at || AppointmentReminder::wasSent($appointment->id, 'email')) {
                continue;
            }

            try {
                DB::transaction(function () use ($appointment) {
                    // Re-check under lock to prevent duplicate sends from concurrent cron runs.
                    $locked = Appointment::where('id', $appointment->id)->lockForUpdate()->first();
                    if (! $locked || $locked->reminder_sent_at || AppointmentReminder::wasSent($locked->id, 'email')) {
                        return;
                    }

                    $isExternal = $locked->is_external
                        || ((int) $locked->client_id === (int) $locked->professional_id);

                    if ($isExternal) {
                        if ($locked->professional) {
                            $locked->professional->notify(new AppointmentReminderNotification($locked));
                        }
                    } else {
                        if ($locked->client) {
                            $locked->client->notify(new AppointmentReminderNotification($locked));
                        }
                        if ($locked->professional && (int) $locked->professional_id !== (int) $locked->client_id) {
                            $locked->professional->notify(new AppointmentReminderNotification($locked));
                        }
                    }

                    AppointmentReminder::create([
                        'appointment_id' => $locked->id,
                        'reminder_type' => 'email',
                        'sent_at' => now(),
                    ]);

                    $locked->update(['reminder_sent_at' => now()]);
                });

                $this->info("Reminder sent for appointment ID: {$appointment->id}");
                $sentCount++;
            } catch (\Exception $e) {
                $this->error("Failed to send reminder for appointment ID: {$appointment->id} - ".$e->getMessage());
            }
        }

        $this->info("Processed {$sentCount} appointment(s).");

        return Command::SUCCESS;
    }
}
