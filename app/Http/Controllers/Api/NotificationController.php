<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\NotificationResource;
use App\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class NotificationController extends Controller
{
    protected function organization(Request $request): Organization
    {
        return $request->attributes->get('organization');
    }

    /**
     * List notifications for a project (filterable, paginated).
     */
    public function index(Request $request, int $project): AnonymousResourceCollection
    {
        $org = $this->organization($request);
        $project = $org->projects()->findOrFail($project);

        $query = $project->notifications();

        // Filterable by status
        if ($request->has('status')) {
            $query->where('status', $request->input('status'));
        }

        // Filterable by channel
        if ($request->has('channel')) {
            $query->where('channel', $request->input('channel'));
        }

        // Filterable by subscriber_id
        if ($request->has('subscriber_id')) {
            $query->where('subscriber_id', $request->input('subscriber_id'));
        }

        // Filterable by alert_rule_id
        if ($request->has('alert_rule_id')) {
            $query->where('alert_rule_id', $request->input('alert_rule_id'));
        }

        // Date range filtering
        if ($request->has('from')) {
            $query->where('created_at', '>=', $request->input('from'));
        }
        if ($request->has('to')) {
            $query->where('created_at', '<=', $request->input('to'));
        }

        $notifications = $query->latest()
            ->paginate($request->input('per_page', 15));

        return NotificationResource::collection($notifications);
    }
}
