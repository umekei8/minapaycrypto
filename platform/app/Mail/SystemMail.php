<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Every e-mail the system sends: HTML (logo, table, one button) with a plain-text
 * copy for mail software that cannot show HTML. The logo is embedded in the message,
 * so it shows without loading remote images. Mails carry only what is needed and a
 * button; details stay in the portals (no wallet addresses, for anti-phishing).
 */
abstract class SystemMail extends Mailable
{
    /** Greeting line, e.g. "山田 様" or "喫茶みなと 御中". */
    abstract protected function greeting(): string;

    abstract protected function subjectLine(): string;

    /** Paragraphs before the table. */
    protected function intro(): array
    {
        return [];
    }

    /** [label => value] rows. */
    protected function rows(): array
    {
        return [];
    }

    /** [label, url] or null. */
    protected function button(): ?array
    {
        return null;
    }

    /** Paragraphs after the button. */
    protected function outro(): array
    {
        return [];
    }

    /** Large code shown in a box (one-time codes). */
    protected function code(): ?string
    {
        return null;
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine());
    }

    public function content(): Content
    {
        return new Content(html: 'mail.layout', text: 'mail.layout-text', with: [
            'greeting' => $this->greeting(), 'intro' => $this->intro(), 'rows' => $this->rows(),
            'button' => $this->button(), 'outro' => $this->outro(), 'code' => $this->code(),
        ]);
    }
}
