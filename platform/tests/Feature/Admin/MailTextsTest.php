<?php

namespace Tests\Feature\Admin;

use App\Mail\SystemMail;
use Tests\TestCase;

/** Every system mail declares editable wording that the admin portal can list and check. */
class MailTextsTest extends TestCase
{
    private const RECIPIENTS = ['加盟店', '代理店', '申込者', 'お問い合わせ者', 'お客様', '担当者', '運営'];

    public function test_every_system_mail_declares_its_texts_and_placeholders(): void
    {
        $checked = 0;
        foreach (glob(app_path('Mail/*.php')) as $file) {
            $class = 'App\\Mail\\'.basename($file, '.php');
            if (! is_subclass_of($class, SystemMail::class) || (new \ReflectionClass($class))->isAbstract()) {
                continue;
            }
            $checked++;
            $name = class_basename($class);

            $this->assertNotSame('', $class::LABEL, "$name: LABEL");
            $this->assertContains($class::RECIPIENT, self::RECIPIENTS, "$name: RECIPIENT");
            $this->assertNotEmpty($class::texts(), "$name: texts()");

            foreach ($class::texts() as $variant => $text) {
                $this->assertNotEmpty($text['label'] ?? null, "$name/$variant: label");
                $parts = array_merge([(string) ($text['subject'] ?? '')], $text['intro'] ?? [], $text['outro'] ?? []);
                preg_match_all('/\{([^{}\s]+)\}/u', implode("\n", $parts), $m);
                foreach (array_unique($m[1]) as $placeholder) {
                    $this->assertArrayHasKey($placeholder, $class::placeholders(), "$name/$variant: {{$placeholder}} is not in placeholders()");
                }
            }
        }

        $this->assertGreaterThan(20, $checked);
    }
}
