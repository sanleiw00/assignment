<?php

namespace Tests\Unit\Pipeline;

use App\Pipeline\HandlerResult;
use App\Pipeline\Handlers\ValidationHandler;
use App\Pipeline\WebhookContext;
use Tests\TestCase;

class ValidationHandlerTest extends TestCase
{
    public function test_rejects_missing_event_type(): void
    {
        $handler = new ValidationHandler();
        $context = new WebhookContext(1, 1, [
            'source' => 'github',
            'payload' => ['data' => 'test'],
        ]);

        $this->assertEquals(HandlerResult::QUIT, $handler->handle($context));
    }

    public function test_rejects_missing_source(): void
    {
        $handler = new ValidationHandler();
        $context = new WebhookContext(1, 1, [
            'event_type' => 'push',
            'payload' => ['data' => 'test'],
        ]);

        $this->assertEquals(HandlerResult::QUIT, $handler->handle($context));
    }

    public function test_rejects_missing_payload(): void
    {
        $handler = new ValidationHandler();
        $context = new WebhookContext(1, 1, [
            'event_type' => 'push',
            'source' => 'github',
        ]);

        $this->assertEquals(HandlerResult::QUIT, $handler->handle($context));
    }

    public function test_accepts_valid_github_payload(): void
    {
        $handler = new ValidationHandler();
        $context = new WebhookContext(1, 1, [
            'event_type' => 'push',
            'source' => 'github',
            'payload' => [
                'repository' => ['full_name' => 'test/repo'],
                'sender' => ['login' => 'dev'],
            ],
        ]);

        $this->assertEquals(HandlerResult::CONTINUE, $handler->handle($context));
    }

    public function test_accepts_valid_monitoring_payload(): void
    {
        $handler = new ValidationHandler();
        $context = new WebhookContext(1, 1, [
            'event_type' => 'alert.triggered',
            'source' => 'monitoring',
            'payload' => [
                'alert_id' => 'mon-123',
                'service' => 'api-gateway',
            ],
        ]);

        $this->assertEquals(HandlerResult::CONTINUE, $handler->handle($context));
    }
}
