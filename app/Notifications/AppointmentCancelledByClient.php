<?php

namespace App\Notifications;

use App\Models\Appointment;
use App\Notifications\Concerns\FormatsAppointmentMail;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AppointmentCancelledByClient extends Notification
{
    use FormatsAppointmentMail;
    use Queueable;

    public function __construct(
        public Appointment $appointment
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $extra = [
            __('notifications.mail.client', ['client' => $this->clientDisplayName()]),
        ];
        if ($this->appointment->cancellation_reason) {
            $extra[] = __('notifications.mail.reason', ['reason' => $this->appointment->cancellation_reason]);
        }
        $extra[] = __('notifications.mail.cancelled_slot_free');

        return $this->appointmentMail(
            $notifiable,
            'notifications.mail.cancelled_subject',
            'notifications.mail.cancelled_by_client_intro',
            $extra
        )
            ->action(__('notifications.mail.view_calendar'), url('/admin/appointments'))
            ->line(__('notifications.mail.thanks'));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'appointment_cancelled_by_client',
            'appointment_id' => $this->appointment->id,
            'service_title' => $this->appointment->service->title ?? '',
            'appointment_date' => $this->appointment->appointment_date?->format('Y-m-d'),
            'appointment_time' => $this->appointment->appointment_time?->format('H:i'),
            'client_name' => $this->clientDisplayName(),
            'cancellation_reason' => $this->appointment->cancellation_reason,
            'message' => __('notifications.appointment_cancelled_by_client', [
                'service' => $this->appointment->service->title ?? '',
            ]),
        ];
    }
}
