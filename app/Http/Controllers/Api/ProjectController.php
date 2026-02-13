<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProjectResource;
use App\Models\Organization;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProjectController extends Controller
{
    /**
     * Get the authenticated organization from the request.
     */
    protected function organization(Request $request): Organization
    {
        return $request->attributes->get('organization');
    }

    /**
     * List the organization's projects.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $org = $this->organization($request);

        $projects = $org->projects()
            ->when($request->has('includes'), function ($query) use ($request) {
                $this->applyIncludes($query, $request->input('includes'));
            })
            ->paginate($request->input('per_page', 15));

        return ProjectResource::collection($projects);
    }

    /**
     * Create a new project.
     */
    public function store(Request $request)
    {
        $org = $this->organization($request);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:1000',
        ]);

        $project = $org->projects()->create($validated);

        return new ProjectResource($project);
    }

    /**
     * Get project detail.
     */
    public function show(Request $request, int $id)
    {
        $org = $this->organization($request);

        $query = $org->projects();

        if ($request->has('includes')) {
            $this->applyIncludes($query, $request->input('includes'));
        }

        $project = $query->findOrFail($id);

        return new ProjectResource($project);
    }

    /**
     * Update a project.
     */
    public function update(Request $request, int $id)
    {
        $org = $this->organization($request);

        $project = $org->projects()->findOrFail($id);

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'description' => 'nullable|string|max:1000',
        ]);

        $project->update($validated);

        return new ProjectResource($project->fresh());
    }

    /**
     * Apply includable relations based on query parameter.
     */
    protected function applyIncludes($query, string $includes): void
    {
        $allowedIncludes = [
            'subscribers' => 'subscribers',
            'alert_rules' => 'alertRules',
            'notifications' => 'notifications',
            'webhook_sources' => 'webhookSources',
        ];

        $requested = array_map('trim', explode(',', $includes));

        foreach ($requested as $include) {
            if (isset($allowedIncludes[$include])) {
                $query->with($allowedIncludes[$include]);
            }
        }
    }
}
