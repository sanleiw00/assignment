<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json([
        'name' => 'AlertHub API',
        'version' => '1.0.0',
        'description' => 'Multi-tenant alert management platform',
        'endpoints' => [
            'authenticated (Bearer token required)' => [
                'GET    /api/projects' => 'List organization projects',
                'POST   /api/projects' => 'Create a project',
                'GET    /api/projects/{id}' => 'Get project detail (supports ?includes=subscribers,alert_rules,notifications,webhook_sources)',
                'PUT    /api/projects/{id}' => 'Update a project',
                'GET    /api/projects/{id}/subscribers' => 'List subscribers (paginated)',
                'POST   /api/projects/{id}/subscribers' => 'Create a subscriber',
                'GET    /api/projects/{id}/notifications' => 'List notifications (filterable: status, channel, subscriber_id, from, to)',
                'GET    /api/projects/{id}/alert-rules' => 'List alert rules',
                'POST   /api/projects/{id}/alert-rules' => 'Create an alert rule',
                'POST   /api/projects/{id}/webhook-sources' => 'Register a webhook source',
            ],
            'public (no auth)' => [
                'POST   /api/webhooks/{project_uuid}/{source_key}' => 'Receive webhook event (returns 202)',
            ],
        ],
    ]);
});
