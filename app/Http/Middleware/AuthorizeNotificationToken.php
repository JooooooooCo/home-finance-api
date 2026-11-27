<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthorizeNotificationToken
{
    /**
     * Handle an incoming request from the notification redirect companion app.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        // 1. Extract token from Authorization Bearer header, or fallback to X-User-Token
        $token = $request->bearerToken();
        if (empty($token)) {
            $token = $request->header('X-User-Token') ?? $request->header('X-Api-Key');
        }

        if (empty($token)) {
            return response()->json([
                'error' => true,
                'message' => 'Unauthenticated: Missing Bearer authorization token in request headers.',
            ], 401);
        }

        // 2. Lookup user by dedicated static notification_token
        $user = User::where('notification_token', $token)->first();

        // 3. Fallback: Check if valid Passport access token
        if (!$user) {
            try {
                if (auth('api')->check()) {
                    $user = auth('api')->user();
                }
            } catch (\Exception $e) {
                // Ignore passport check failure and proceed to unauthorized response
            }
        }

        if (!$user) {
            return response()->json([
                'error' => true,
                'message' => 'Unauthorized: Invalid notification authentication token.',
            ], 401);
        }

        // 4. Authenticate user for this request context
        Auth::setUser($user);
        $request->setUserResolver(function () use ($user) {
            return $user;
        });

        // 5. Automatically resolve tenant / cost center
        $tenantId = (int) $request->header('X-Tenant-ID');
        if (!$tenantId || $tenantId <= 0) {
            $tenantId = $user->current_cost_center_id ?? $user->costCenters()->first()?->id;
        }
        $user->tenant_id = $tenantId;

        return $next($request);
    }
}
