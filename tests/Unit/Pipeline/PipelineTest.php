<?php

namespace Tests\Unit\Pipeline;

use App\Pipeline\Handler;
use App\Pipeline\HandlerResult;
use App\Pipeline\Pipeline;
use App\Pipeline\WebhookContext;
use Tests\TestCase;

class PipelineTest extends TestCase
{
    protected function makeContext(): WebhookContext
    {
        return new WebhookContext(
            projectId: 1,
            webhookSourceId: 1,
            payload: [
                'event_type' => 'push',
                'source' => 'github',
                'payload' => ['sender' => ['email' => 'test@example.com']],
            ],
        );
    }

    public function test_pipeline_runs_all_handlers_on_continue(): void
    {
        $handler1 = new class extends Handler {
            public bool $ran = false;
            public function handle(WebhookContext $context): HandlerResult
            {
                $this->ran = true;
                return HandlerResult::CONTINUE;
            }
        };

        $handler2 = new class extends Handler {
            public bool $ran = false;
            public function handle(WebhookContext $context): HandlerResult
            {
                $this->ran = true;
                return HandlerResult::CONTINUE;
            }
        };

        $pipeline = new Pipeline();
        $pipeline->addHandler($handler1)->addHandler($handler2);

        $pipeline->process($this->makeContext());

        $this->assertTrue($handler1->ran);
        $this->assertTrue($handler2->ran);
    }

    public function test_pipeline_stops_on_quit(): void
    {
        $handler1 = new class extends Handler {
            public function handle(WebhookContext $context): HandlerResult
            {
                $context->quitReason = 'test quit';
                return HandlerResult::QUIT;
            }
        };

        $handler2 = new class extends Handler {
            public bool $ran = false;
            public function handle(WebhookContext $context): HandlerResult
            {
                $this->ran = true;
                return HandlerResult::CONTINUE;
            }
        };

        $pipeline = new Pipeline();
        $pipeline->addHandler($handler1)->addHandler($handler2);

        $context = $pipeline->process($this->makeContext());

        $this->assertFalse($handler2->ran);
        $this->assertEquals('test quit', $context->quitReason);
    }

    public function test_pipeline_skip_to_dispatch(): void
    {
        $dispatchHandler = new class extends Handler {
            public bool $ran = false;
            public function handle(WebhookContext $context): HandlerResult
            {
                $this->ran = true;
                return HandlerResult::CONTINUE;
            }
        };

        $handler1 = new class extends Handler {
            public function handle(WebhookContext $context): HandlerResult
            {
                return HandlerResult::SKIP_TO_DISPATCH;
            }
        };

        $handler2 = new class extends Handler {
            public bool $ran = false;
            public function handle(WebhookContext $context): HandlerResult
            {
                $this->ran = true;
                return HandlerResult::CONTINUE;
            }
        };

        $pipeline = new Pipeline();
        $pipeline->addHandler($handler1)->addHandler($handler2);
        $pipeline->setDispatchHandler($dispatchHandler);

        $pipeline->process($this->makeContext());

        $this->assertTrue($dispatchHandler->ran);
        $this->assertFalse($handler2->ran);
    }
}
