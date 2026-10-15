<?php

namespace App\Mail;

use App\Models\OtpCode;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OtpMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        private readonly OtpCode $otpCode,
        private readonly string $plainCode,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Your verification code - '.config('app.name'),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.otp',
            with: [
                'otpCode' => $this->otpCode,
                'plainCode' => $this->plainCode,
                'expiresInMinutes' => $this->otpCode->expires_at->diffInMinutes(now()) ?: 10,
            ],
        );
    }
}
