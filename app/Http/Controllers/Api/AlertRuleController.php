<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\AlertRuleResource;
use App\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AlertRuleController extends Controller
{
    protected function organization(Request $request): Organization
    {
        return $request->attributes->get('organization');
    }

    /**
     * List alert rules for a project.
     */
    public function index(Request $request, int $project): AnonymousResourceCollection
    {
        $org = $this->organization($request);
        $project = $org->projects()->findOrFail($project);

        $rules = $project->alertRules()
            ->paginate($request->input('per_page', 15));

        return AlertRuleResource::collection($rules);
    }

    /**
     * Create an alert rule for a project.
     */
    public function store(Request $request, int $project)
    {
        $org = $this->organization($request);
        $project = $org->projects()->findOrFail($project);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'source_type' => 'required|in:github,stripe,monitoring,custom',
            'event_type' => 'required|string|max:255',
            'conditions' => 'nullable|array',
            'action' => 'required|in:notify,escalate,digest',
            'priority' => 'sometimes|in:low,medium,high,critical',
            'is_active' => 'sometimes|boolean',
        ]);

        $rule = $project->alertRules()->create($validated);

        return new AlertRuleResource($rule);
    }
}
