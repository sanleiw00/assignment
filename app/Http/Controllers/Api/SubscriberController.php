<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\SubscriberResource;
use App\Models\Organization;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SubscriberController extends Controller
{
    protected function organization(Request $request): Organization
    {
        return $request->attributes->get('organization');
    }

    /**
     * List subscribers for a project (paginated).
     */
    public function index(Request $request, int $project): AnonymousResourceCollection
    {
        $org = $this->organization($request);
        $project = $org->projects()->findOrFail($project);

        $subscribers = $project->subscribers()
            ->paginate($request->input('per_page', 15));

        return SubscriberResource::collection($subscribers);
    }

    /**
     * Create a subscriber for a project.
     */
    public function store(Request $request, int $project)
    {
        $org = $this->organization($request);
        $project = $org->projects()->findOrFail($project);

        $validated = $request->validate([
            'email' => 'nullable|email|max:255',
            'external_id' => 'nullable|string|max:255',
            'name' => 'required|string|max:255',
            'metadata' => 'nullable|array',
        ]);

        if (empty($validated['email']) && empty($validated['external_id'])) {
            return response()->json([
                'message' => 'The given data was invalid.',
                'errors' => [
                    'email' => ['Either email or external_id is required.'],
                ],
            ], 422);
        }

        $subscriber = $project->subscribers()->create($validated);

        return new SubscriberResource($subscriber);
    }
}
