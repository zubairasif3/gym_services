<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureEmailIsVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user instanceof MustVerifyEmail && ! $user->hasVerifiedEmail()) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'error' => __('web.booking.email_unverified_text'),
                    'code' => 'email_unverified',
                    'verify_url' => route('verification.notice'),
                ], 403);
            }

            return redirect()->route('verification.notice');
        }

        return $next($request);
    }
}
