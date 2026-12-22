<?php

namespace App\Notifications;

use App\Models\OwnerPayout;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PayoutStatusNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly OwnerPayout $payout) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $status = ucfirst($this->payout->status);
        $details = [
            'Payout Ref' => $this->payout->payout_reference,
            'Amount' => '₹'.number_format((float) $this->payout->amount, 2),
            'Status' => $status,
        ];
        if ($this->payout->rejection_reason) {
            $details['Reason'] = $this->payout->rejection_reason;
        }

        return (new MailMessage)
            ->subject("Payout {$status} - {$this->payout->payout_reference}")
            ->view('emails.notification', [
                'eyebrow' => 'OWNER PAYOUT',
                'heading' => "Payout {$status}",
                'recipientName' => $notifiable->name ?? 'Owner',
                'bodyText' => "Your payout request of ₹{$this->payout->amount} has been {$this->payout->status}.",
                'details' => $details,
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'payout_id' => $this->payout->id,
            'payout_reference' => $this->payout->payout_reference,
            'status' => $this->payout->status,
            'amount' => $this->payout->amount,
            'title' => 'Payout ' . ucfirst($this->payout->status),
            'message' => "Payout {$this->payout->payout_reference} (₹{$this->payout->amount}) is {$this->payout->status}.",
        ];
    }
}
