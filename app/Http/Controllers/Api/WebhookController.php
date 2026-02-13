<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessWebhookEvent;
use App\Models\Project;
use App\Models\WebhookSource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class WebhookController extends Controller
{
    /**
     * Receive a webhook event.
     *
     * This endpoint is public -- no auth token required.
     * Uses project UUID and source key for identification.
     *
     * POST /api/webhooks/{projectUuid}/{sourceKey}
     */
    public function receive(Request $request, string $projectUuid, string $sourceKey)
    {
        // Find the project by UUID
        $project = Project::where('uuid', $projectUuid)->first();

        if (!$project) {
            return response()->json([
                'message' => 'Project not found.',
            ], 404);
        }

        // Find the webhook source
        $webhookSource = WebhookSource::where('project_id', $project->id)
            ->where('source_key', $sourceKey)
            ->first();

        if (!$webhookSource) {
            return response()->json([
                'message' => 'Webhook source not found.',
            ], 404);
        }

        if (!$webhookSource->is_active) {
            return response()->json([
                'message' => 'Webhook source is inactive.',
            ], 422);
        }

        // Optionally verify signature if signing_secret is configured
        if ($webhookSource->signing_secret) {
            if (!$this->verifySignature($request, $webhookSource->signing_secret)) {
                Log::warning('Webhook signature verification failed', [
                    'project_id' => $project->id,
                    'source_key' => $sourceKey,
                ]);

                return response()->json([
                    'message' => 'Invalid signature.',
                ], 403);
            }
        }

        $payload = $request->all();

        // Dispatch the processing job to the queue
        ProcessWebhookEvent::dispatch(
            $project->id,
            $webhookSource->id,
            $payload
        );

        Log::info('Webhook received and queued', [
            'project_id' => $project->id,
            'source_key' => $sourceKey,
            'event_type' => $payload['event_type'] ?? 'unknown',
        ]);

        return response()->json([
            'message' => 'Webhook received and queued for processing.',
        ], 202);
    }

    /**
     * Verify the webhook request signature.
     */
    protected function verifySignature(Request $request, string $secret): bool
    {
        $signature = $request->header('X-Webhook-Signature')
            ?? $request->header('X-Hub-Signature-256')
            ?? $request->header('Stripe-Signature');

        if (!$signature) {
            return false;
        }

        $computedSignature = hash_hmac('sha256', $request->getContent(), $secret);

        return hash_equals($computedSignature, $signature);
    }
}
