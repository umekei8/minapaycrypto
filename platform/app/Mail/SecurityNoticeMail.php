<?php

namespace App\Mail;

use App\Support\Portal;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Sent to the user whenever a security setting of their account changes. */
class SecurityNoticeMail extends Mailable
{
    public function __construct(public Portal $portal, public string $name, public string $event, public ?string $ip, public string $at) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: '【みなペイ Crypto】セキュリティ設定が変更されました');
    }

    public function content(): Content
    {
        return new Content(text: 'mail.security-notice');
    }
}
