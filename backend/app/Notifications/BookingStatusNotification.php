<?php

namespace App\Notifications;

use App\Models\Booking;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class BookingStatusNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly Booking $booking,
        private readonly string $title,
        private readonly string $messageText,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("{$this->title} - {$this->booking->booking_reference}")
            ->view('emails.notification', [
                'eyebrow' => 'BOOKING UPDATE',
                'heading' => $this->title,
                'recipientName' => $notifiable->name ?? 'Customer',
                'bodyText' => $this->messageText,
                'details' => [
                    'Booking Ref' => $this->booking->booking_reference,
                    'Product' => $this->booking->product?->title ?? 'Rental Item',
                    'Total Payable' => '₹'.number_format((float) $this->booking->total_payable, 2),
                ],
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'booking_id' => $this->booking->id,
            'booking_reference' => $this->booking->booking_reference,
            'status' => $this->booking->status->value,
            'title' => $this->title,
            'message' => $this->messageText,
        ];
    }
}
