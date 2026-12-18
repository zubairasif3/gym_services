<?php

namespace App\Notifications;

use App\Models\Appointment;
use App\Notifications\Concerns\FormatsAppointmentMail;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NewBookingRequest extends Notification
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
            'notifications.mail.new_booking_subject',
            'notifications.mail.new_booking_intro',
            [
                __('notifications.mail.client', ['client' => $this->clientDisplayName()]),
                __('notifications.mail.client_email', ['email' => $this->appointment->client_email ?? '']),
                __('notifications.mail.new_booking_review'),
            ]
        )
            ->action(__('notifications.mail.view_request'), url('/admin/appointments/'.$this->appointment->id.'/edit'))
            ->line(__('notifications.mail.thanks'));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'new_booking_request',
            'appointment_id' => $this->appointment->id,
            'service_title' => $this->appointment->service->title ?? '',
            'appointment_date' => $this->appointment->appointment_date?->format('Y-m-d'),
            'appointment_time' => $this->appointment->appointment_time?->format('H:i'),
            'client_name' => $this->clientDisplayName(),
            'message' => __('notifications.new_booking_request', [
                'service' => $this->appointment->service->title ?? '',
                'client' => $this->appointment->client_name ?? '',
            ]),
        ];
    }
}
