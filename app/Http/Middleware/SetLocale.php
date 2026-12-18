<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $allowedLocales = ['en', 'it'];
        $locale = session('locale');
        if (! in_array($locale, $allowedLocales, true)) {
            $userLocale = $request->user()?->locale;
            $locale = in_array($userLocale, $allowedLocales, true) ? $userLocale : 'en';
        }

        app()->setLocale($locale);

        return $next($request);
    }
}

