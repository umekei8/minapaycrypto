<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class StagingTest extends TestCase
{
    use RefreshDatabase;

    public function test_production_pages_have_no_staging_banner(): void
    {
        $this->get('/merchant/login')->assertOk()->assertDontSee('検証環境');
    }

    public function test_staging_marks_pages_and_mail_subjects(): void
    {
        $this->app['env'] = 'staging';
        (new AppServiceProvider($this->app))->boot();
        $this->get('/merchant/login')->assertOk()->assertSee('検証環境（staging）');

        config(['mail.default' => 'array']);
        $subject = null;
        Event::listen(MessageSending::class, function (MessageSending $e) use (&$subject) {
            $subject = $e->message->getSubject();
        });
        Mail::raw('x', fn ($m) => $m->to('a@example.com')->subject('件名'));
        $this->assertSame('【検証環境】件名', $subject);
    }
}
