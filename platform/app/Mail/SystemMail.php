<?php

namespace App\Mail;

use App\Models\MailTemplate;
use Illuminate\Database\QueryException;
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
    /** Name and recipient shown in the admin portal's mail templates. */
    public const LABEL = '';

    public const RECIPIENT = '';

    /** The language the admin portal's template editor works in (the operator's wording per language comes later). */
    public const TEMPLATE_LOCALE = 'ja';

    private ?MailTemplate $override = null;

    private bool $overrideLoaded = false;

    /**
     * Built-in wording: variant => ['label' => …, 'subject' => '…', 'intro' => ['…'], 'outro' => ['…']].
     * {名前} placeholders are filled from vars(); a paragraph that comes out empty is left out.
     * The operator can replace the parts listed here, per variant, in the admin portal.
     */
    public static function texts(): array
    {
        return [];
    }

    /** Placeholder name => what it holds (help text in the admin portal). */
    public static function placeholders(): array
    {
        return [];
    }

    /** Which entry of texts() this mail uses. */
    public function variant(): string
    {
        return 'default';
    }

    /** Placeholder values. */
    protected function vars(): array
    {
        return [];
    }

    /** Greeting line, e.g. "山田 様" or "喫茶みなと 御中". */
    abstract protected function greeting(): string;

    protected function subjectLine(): string
    {
        return $this->fill(self::t((string) (static::texts()[$this->variant()]['subject'] ?? '')));
    }

    /** Paragraphs before the table. */
    protected function intro(): array
    {
        return $this->paragraphs(array_map(self::t(...), static::texts()[$this->variant()]['intro'] ?? []));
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
        return $this->paragraphs(array_map(self::t(...), static::texts()[$this->variant()]['outro'] ?? []));
    }

    /** Large code shown in a box (one-time codes). */
    protected function code(): ?string
    {
        return null;
    }

    public function envelope(): Envelope
    {
        $own = $this->override()?->subject;

        return new Envelope(subject: $own !== null ? $this->fill($own) : $this->subjectLine());
    }

    public function content(): Content
    {
        $o = $this->override();

        return new Content(html: 'mail.layout', text: 'mail.layout-text', with: [
            'greeting' => $this->greeting(), 'rows' => $this->rows(), 'button' => $this->button(), 'code' => $this->code(),
            'intro' => $o?->intro !== null ? $this->paragraphs(self::split($o->intro)) : $this->intro(),
            'outro' => $o?->outro !== null ? $this->paragraphs(self::split($o->outro)) : $this->outro(),
        ]);
    }

    /** The operator's wording for this mail and variant, if any (only for parts this mail lets be edited). */
    private function override(): ?MailTemplate
    {
        if (! $this->overrideLoaded) {
            $this->overrideLoaded = true;
            try {
                $this->override = isset(static::texts()[$this->variant()])
                    ? MailTemplate::where('mail', class_basename(static::class))->where('variant', $this->variant())
                        ->where('locale', app()->getLocale())->first()
                    : null;
            } catch (QueryException $e) {
                // The built-in wording still goes out: a failed lookup must never hold back a mail
                // such as a login code.
                report($e);
            }
        }

        return $this->override;
    }

    /** Built-in wording in the mail's language: lang/en.json holds the English of each Japanese text. */
    protected static function t(string $text): string
    {
        return $text === '' ? '' : (string) __($text);
    }

    protected function fill(string $text): string
    {
        $vars = [];
        foreach ($this->vars() as $k => $v) {
            $vars['{'.$k.'}'] = (string) $v;
        }

        return trim(strtr($text, $vars));
    }

    /** @param list<string> $paragraphs */
    protected function paragraphs(array $paragraphs): array
    {
        return array_values(array_filter(array_map(fn ($p) => $this->fill($p), $paragraphs), fn ($p) => $p !== ''));
    }

    /** Paragraphs typed in a text area: separated by an empty line. */
    public static function split(string $text): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R\s*\R/u', str_replace("\r\n", "\n", $text))), fn ($p) => $p !== ''));
    }

    public static function join(array $paragraphs): string
    {
        return implode("\n\n", $paragraphs);
    }
}
