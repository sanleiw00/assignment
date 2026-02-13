<?php

namespace Tests\Unit\Pipeline;

use App\Pipeline\HandlerResult;
use App\Pipeline\Handlers\DeduplicationHandler;
use App\Pipeline\WebhookContext;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class DeduplicationHandlerTest extends TestCase
{
    public function test_allows_first_event(): void
    {
        Cache::flush();

        $handler = new DeduplicationHandler();
        $context = new WebhookContext(1, 1, [
            'event_type' => 'push',
            'source' => 'github',
            'payload' => ['id' => 'unique-1'],
        ]);

        $result = $handler->handle($context);

        $this->assertEquals(HandlerResult::CONTINUE, $result);
    }

    public function test_rejects_duplicate_event(): void
    {
        Cache::flush();

        $handler = new DeduplicationHandler();
        $payload = [
            'event_type' => 'push',
            'source' => 'github',
            'payload' => ['id' => 'duplicate-check'],
        ];

        $context1 = new WebhookContext(1, 1, $payload);
        $context2 = new WebhookContext(1, 1, $payload);

        $handler->handle($context1); // First pass
        $result = $handler->handle($context2); // Duplicate

        $this->assertEquals(HandlerResult::QUIT, $result);
    }

    public function test_allows_different_events(): void
    {
        Cache::flush();

        $handler = new DeduplicationHandler();

        $context1 = new WebhookContext(1, 1, [
            'event_type' => 'push',
            'source' => 'github',
            'payload' => ['id' => 'event-1'],
        ]);

        $context2 = new WebhookContext(1, 1, [
            'event_type' => 'push',
            'source' => 'github',
            'payload' => ['id' => 'event-2'],
        ]);

        $this->assertEquals(HandlerResult::CONTINUE, $handler->handle($context1));
        $this->assertEquals(HandlerResult::CONTINUE, $handler->handle($context2));
    }
}
