<?php

namespace App\Mail;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ResetPasswordOtpMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly User $user,
        public readonly string $otpCode,
        public readonly int $expiresMinutes = 10,
    ) {}

    public function envelope(): Envelope
    {
        $platformName = (string) Setting::getValue('platform_name', 'RentAnything');

        return new Envelope(
            subject: "{$this->otpCode} is your {$platformName} password reset OTP",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.reset-password-otp',
            with: [
                'platformName' => (string) Setting::getValue('platform_name', 'RentAnything'),
                'supportEmail' => (string) Setting::getValue('contact_email', 'support@rentanything.local'),
            ],
        );
    }
}
