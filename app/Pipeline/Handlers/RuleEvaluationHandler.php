<?php

namespace App\Pipeline\Handlers;

use App\Models\AlertRule;
use App\Pipeline\Handler;
use App\Pipeline\HandlerResult;
use App\Pipeline\WebhookContext;
use Illuminate\Support\Facades\Log;

/**
 * Match active alert rules to the event based on source_type,
 * event_type, and conditions. If no rules match, return QUIT.
 */
class RuleEvaluationHandler extends Handler
{
    public function handle(WebhookContext $context): HandlerResult
    {
        $sourceType = $context->payload['source'] ?? null;
        $eventType = $context->payload['event_type'] ?? null;
        $payloadData = $context->payload['payload'] ?? [];

        // Find matching active rules
        $matchedRules = AlertRule::where('project_id', $context->projectId)
            ->where('is_active', true)
            ->where('source_type', $sourceType)
            ->where('event_type', $eventType)
            ->get()
            ->filter(function (AlertRule $rule) use ($payloadData) {
                return $this->evaluateConditions($rule->conditions, $payloadData);
            });

        if ($matchedRules->isEmpty()) {
            $context->quitReason = "No matching rules for source={$sourceType}, event={$eventType}";
            Log::info('RuleEvaluationHandler: No rules matched', [
                'project_id' => $context->projectId,
                'source_type' => $sourceType,
                'event_type' => $eventType,
            ]);
            return HandlerResult::QUIT;
        }

        $context->matchedRules = $matchedRules;

        Log::info('RuleEvaluationHandler: Rules matched', [
            'project_id' => $context->projectId,
            'matched_count' => $matchedRules->count(),
            'rule_ids' => $matchedRules->pluck('id')->toArray(),
        ]);

        return HandlerResult::CONTINUE;
    }

    /**
     * Evaluate rule conditions against the payload.
     * Conditions are key-value pairs that must match in the payload.
     * Empty/null conditions always match.
     */
    protected function evaluateConditions(?array $conditions, array $payload): bool
    {
        if (empty($conditions)) {
            return true;
        }

        foreach ($conditions as $key => $expectedValue) {
            $actualValue = data_get($payload, $key);
            if ($actualValue === null || $actualValue !== $expectedValue) {
                return false;
            }
        }

        return true;
    }
}
