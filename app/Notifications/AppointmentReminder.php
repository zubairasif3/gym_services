<?php

namespace App\Notifications;

use App\Models\Appointment;
use App\Notifications\Concerns\FormatsAppointmentMail;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AppointmentReminder extends Notification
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
        $appointmentUrl = (int) ($notifiable->user_type ?? 0) === 3
            ? url('/admin/appointments/'.$this->appointment->id.'/edit')
            : route('appointments.index');

        return $this->appointmentMail(
            $notifiable,
            'notifications.mail.reminder_subject',
            'notifications.mail.reminder_intro',
            [
                __('notifications.mail.professional', ['professional' => $this->professionalDisplayName()]),
                __('notifications.mail.reminder_arrive'),
            ]
        )
            ->action(__('notifications.mail.view_appointment'), $appointmentUrl)
            ->line(__('notifications.mail.thanks'));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'appointment_reminder',
            'appointment_id' => $this->appointment->id,
            'service_title' => $this->appointment->service->title ?? '',
            'appointment_date' => $this->appointment->appointment_date?->format('Y-m-d'),
            'appointment_time' => $this->appointment->appointment_time?->format('H:i'),
            'professional_name' => $this->professionalDisplayName(),
            'message' => __('notifications.appointment_reminder', [
                'service' => $this->appointment->service->title ?? '',
            ]),
        ];
    }
}
