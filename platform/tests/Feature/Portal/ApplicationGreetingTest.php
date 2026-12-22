<?php

namespace Tests\Feature\Portal;

use App\Mail\AgentApplicationMail;
use App\Mail\ApplicationMail;
use App\Models\AgentApplication;
use App\Models\MerchantApplication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The mails to applicants are addressed by the representative's name, never a generic "お客様". */
class ApplicationGreetingTest extends TestCase
{
    use RefreshDatabase;

    public function test_merchant_application_mails_use_the_representative_name(): void
    {
        $app = new MerchantApplication(['public_id' => 'APP-TEST', 'store_name' => '喫茶みなと', 'representative' => '佐藤 花子']);
        foreach (['received', 'documents', 'rejected'] as $kind) {
            $html = (new ApplicationMail($app, $kind))->render();
            $this->assertStringContainsString('佐藤 花子 様', $html, $kind);
            $this->assertStringNotContainsString('お客様', $html, $kind);
        }
    }

    public function test_agent_application_mails_use_the_representative_name(): void
    {
        $app = new AgentApplication(['public_id' => 'AAPP-TEST', 'company' => 'デモ商事', 'representative' => '鈴木 一郎']);
        $html = (new AgentApplicationMail($app, 'received'))->render();
        $this->assertStringContainsString('鈴木 一郎 様', $html);
        $this->assertStringNotContainsString('お客様', $html);
    }
}
