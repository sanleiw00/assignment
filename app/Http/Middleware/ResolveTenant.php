<?php

namespace App\Http\Middleware;

use App\Models\Organization;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveTenant
{
    /**
     * Resolve the organization from the Bearer API token.
     * Sets the organization on the request for downstream controllers.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();

        if (!$token) {
            return response()->json([
                'message' => 'Authentication required. Provide a Bearer token in the Authorization header.',
            ], 401);
        }

        $organization = Organization::where('api_token', $token)->first();

        if (!$organization) {
            return response()->json([
                'message' => 'Invalid API token.',
            ], 401);
        }

        // Store the organization on the request so controllers can access it
        $request->merge(['organization' => $organization]);
        $request->attributes->set('organization', $organization);

        return $next($request);
    }
}
