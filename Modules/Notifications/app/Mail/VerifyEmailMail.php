<?php

declare(strict_types=1);

namespace Modules\Notifications\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class VerifyEmailMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $recipientName,
        public readonly string $verificationUrl,
        public readonly string $roleLabelAr = 'مستخدم',
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'منصة مكان — تأكيد البريد الإلكتروني (EML-01)');
    }

    public function content(): Content
    {
        return new Content(view: 'notifications::emails.eml_01_verify');
    }
}
