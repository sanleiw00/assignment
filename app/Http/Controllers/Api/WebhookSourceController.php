<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\WebhookSourceResource;
use App\Models\Organization;
use Illuminate\Http\Request;

class WebhookSourceController extends Controller
{
    protected function organization(Request $request): Organization
    {
        return $request->attributes->get('organization');
    }

    /**
     * Register a webhook source for a project.
     */
    public function store(Request $request, int $project)
    {
        $org = $this->organization($request);
        $project = $org->projects()->findOrFail($project);

        $validated = $request->validate([
            'source_key' => 'required|string|max:255',
            'source_type' => 'required|in:github,stripe,monitoring,custom',
            'name' => 'required|string|max:255',
            'signing_secret' => 'nullable|string|max:255',
            'event_mappings' => 'nullable|array',
            'is_active' => 'sometimes|boolean',
        ]);

        // Ensure source_key is unique per project
        if ($project->webhookSources()->where('source_key', $validated['source_key'])->exists()) {
            return response()->json([
                'message' => 'The given data was invalid.',
                'errors' => [
                    'source_key' => ['This source key already exists for this project.'],
                ],
            ], 422);
        }

        $webhookSource = $project->webhookSources()->create($validated);

        return new WebhookSourceResource($webhookSource);
    }
}
