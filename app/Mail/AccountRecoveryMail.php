<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class AccountRecoveryMail extends Mailable
{
    public function __construct(public readonly string $resetUrl, public readonly int $ttlMinutes, public readonly string $purpose = 'reset') {}

    public function envelope(): Envelope
    {
        $purpose = $this->purpose === 'invite' ? 'Shop invitation / ግብዣ / Affeerraa' : 'Password recovery / የይለፍ ቃል መመለሻ / Jecha icciitii deebisuu';

        return new Envelope(subject: $purpose.' — '.config('app.name'));
    }

    public function content(): Content
    {
        $view = $this->purpose === 'invite' ? 'mail.account-invitation' : 'mail.account-recovery';

        return new Content(view: $view, text: $view.'-text');
    }
}
