<?php

namespace App\Notifications;

use App\Models\Appointment;
use App\Notifications\Concerns\FormatsAppointmentMail;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AppointmentRequestReceived extends Notification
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
        return $this->appointmentMail(
            $notifiable,
            'notifications.mail.request_received_subject',
            'notifications.mail.request_received_intro',
            [
                __('notifications.mail.professional', ['professional' => $this->professionalDisplayName()]),
                __('notifications.mail.request_received_pending'),
            ]
        )
            ->action(__('notifications.mail.view_appointment'), route('appointments.index'))
            ->line(__('notifications.mail.thanks'));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'appointment_request_received',
            'appointment_id' => $this->appointment->id,
            'service_title' => $this->appointment->service->title ?? '',
            'appointment_date' => $this->appointment->appointment_date?->format('Y-m-d'),
            'appointment_time' => $this->appointment->appointment_time?->format('H:i'),
            'professional_name' => $this->professionalDisplayName(),
            'message' => __('notifications.appointment_request_received', [
                'service' => $this->appointment->service->title ?? '',
            ]),
        ];
    }
}
