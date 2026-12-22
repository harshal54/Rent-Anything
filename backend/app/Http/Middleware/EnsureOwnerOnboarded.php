<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureOwnerOnboarded
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->canListProducts()) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'message' => 'Complete owner verification and registration payment before listing products.',
                ], Response::HTTP_FORBIDDEN);
            }

            return redirect()
                ->route('owner.onboarding')
                ->with('warning', 'Complete owner verification and registration payment before listing products.');
        }

        return $next($request);
    }
}
