<?php

declare(strict_types=1);

namespace Modules\Notifications\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AccountApprovedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $recipientName,
        public readonly string $displayCode,
        public readonly ?string $referralUrl = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'منصة مكان — تم اعتماد وتفعيل حسابك (EML-02)');
    }

    public function content(): Content
    {
        return new Content(view: 'notifications::emails.eml_02_approved');
    }
}
