<?php

namespace App\Mail;

use App\Support\Portal;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class LoginCodeMail extends Mailable
{
    public function __construct(public Portal $portal, public string $name, public string $code, public int $minutes) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: '【みなペイ Crypto】ログイン確認コード '.$this->code);
    }

    public function content(): Content
    {
        return new Content(text: 'mail.login-code');
    }
}
