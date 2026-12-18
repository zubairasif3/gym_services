<?php

namespace App\Notifications;

use App\Models\Appointment;
use App\Notifications\Concerns\FormatsAppointmentMail;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AppointmentCancelledByProfessional extends Notification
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
            __('notifications.mail.professional', ['professional' => $this->professionalDisplayName()]),
        ];
        if ($this->appointment->cancellation_reason) {
            $extra[] = __('notifications.mail.reason', ['reason' => $this->appointment->cancellation_reason]);
        }
        $extra[] = __('notifications.mail.cancelled_by_pro_apology');

        $bookUrl = url('/appointments/book/'.($this->appointment->professional->username ?? ''));

        return $this->appointmentMail(
            $notifiable,
            'notifications.mail.cancelled_subject',
            'notifications.mail.cancelled_by_pro_intro',
            $extra
        )
            ->action(__('notifications.mail.book_new'), $bookUrl)
            ->line(__('notifications.mail.thanks'));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'appointment_cancelled_by_professional',
            'appointment_id' => $this->appointment->id,
            'service_title' => $this->appointment->service->title ?? '',
            'appointment_date' => $this->appointment->appointment_date?->format('Y-m-d'),
            'appointment_time' => $this->appointment->appointment_time?->format('H:i'),
            'professional_name' => $this->professionalDisplayName(),
            'cancellation_reason' => $this->appointment->cancellation_reason,
            'message' => __('notifications.appointment_cancelled_by_professional', [
                'service' => $this->appointment->service->title ?? '',
            ]),
        ];
    }
}
