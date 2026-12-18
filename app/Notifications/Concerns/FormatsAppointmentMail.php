<?php

namespace App\Notifications\Concerns;

use Illuminate\Notifications\Messages\MailMessage;

trait FormatsAppointmentMail
{
    protected function appointmentMail(object $notifiable, string $subjectKey, string $introKey, array $extraLines = []): MailMessage
    {
        $appointment = $this->appointment->loadMissing(['service', 'professional', 'client']);
        $locale = app()->getLocale();
        $date = $appointment->appointment_date?->copy()->locale($locale)->translatedFormat('F d, Y')
            ?? '';
        $time = $appointment->appointment_time?->format('H:i') ?? '';

        $mail = (new MailMessage)
            ->subject(__($subjectKey))
            ->greeting(__('notifications.mail.greeting', ['name' => $notifiable->name ?? '']))
            ->line(__($introKey));

        $mail->line(__('notifications.mail.service', ['service' => $appointment->service->title ?? '']));
        $mail->line(__('notifications.mail.date', ['date' => $date]));
        $mail->line(__('notifications.mail.time', ['time' => $time]));

        foreach ($extraLines as $line) {
            if ($line) {
                $mail->line($line);
            }
        }

        return $mail;
    }

    protected function professionalDisplayName(): string
    {
        $professional = $this->appointment->professional;

        return trim(($professional->name ?? '').' '.($professional->surname ?? ''));
    }

    protected function clientDisplayName(): string
    {
        return trim(($this->appointment->client_name ?? '').' '.($this->appointment->client_surname ?? ''));
    }
}
