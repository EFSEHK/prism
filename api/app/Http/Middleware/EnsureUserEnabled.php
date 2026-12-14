<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user) {
            return $next($request);
        }

        if ($user->disabled_at !== null) {
            $user->currentAccessToken()?->delete();

            return response()->json(['message' => 'Account disabled.'], 401);
        }

        if (Schema::hasColumn('students', 'is_active')) {
            $profile = $user->studentProfile;
            if ($profile && $profile->is_active === false) {
                $user->currentAccessToken()?->delete();

                return response()->json(['message' => 'Student account inactive.'], 401);
            }
        }

        return $next($request);
    }
}
