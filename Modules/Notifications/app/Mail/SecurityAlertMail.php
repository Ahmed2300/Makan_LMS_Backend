<?php

declare(strict_types=1);

namespace Modules\Notifications\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SecurityAlertMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $alertType,
        public readonly string $details,
        public readonly ?string $ipAddress = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'تنبيه أمني عاجل — منصة مكان (EML-05)');
    }

    public function content(): Content
    {
        return new Content(view: 'notifications::emails.eml_05_security_alert');
    }
}
