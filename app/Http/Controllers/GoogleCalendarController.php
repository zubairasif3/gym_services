<?php

namespace App\Http\Controllers;

use App\Filament\Pages\GoogleCalendarSettings;
use App\Services\GoogleCalendar\GoogleCalendarClient;
use App\Services\GoogleCalendar\GoogleCalendarSyncService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class GoogleCalendarController extends Controller
{
    public function __construct(
        protected GoogleCalendarClient $client,
        protected GoogleCalendarSyncService $sync,
    ) {}

    public function redirect(Request $request): RedirectResponse
    {
        $this->ensureProfessional($request);

        if (! $this->client->isConfigured()) {
            return redirect(GoogleCalendarSettings::getUrl())
                ->with('google_calendar_error', __('admin.google_calendar.configuration_missing'));
        }

        $state = Str::random(40);
        $request->session()->put('google_calendar_oauth_state', $state);

        return redirect()->away($this->client->authorizationUrl($state));
    }

    public function callback(Request $request): RedirectResponse
    {
        $this->ensureProfessional($request);

        $expected = $request->session()->pull('google_calendar_oauth_state');
        $state = $request->query('state');

        if (! is_string($expected) || ! is_string($state) || ! hash_equals($expected, $state)) {
            abort(403);
        }

        if ($request->filled('error')) {
            return redirect(GoogleCalendarSettings::getUrl())
                ->with('google_calendar_error', 'Google authorization was declined.');
        }

        $code = $request->query('code');
        if (! is_string($code) || $code === '') {
            return redirect(GoogleCalendarSettings::getUrl())
                ->with('google_calendar_error', 'Google did not return an authorization code.');
        }

        try {
            $this->sync->connectFromCode($request->user(), $code);
        } catch (\Throwable $e) {
            Log::error('Google Calendar OAuth callback failed', [
                'user_id' => $request->user()->id,
                'message' => $e->getMessage(),
            ]);

            return redirect(GoogleCalendarSettings::getUrl())
                ->with('google_calendar_error', 'Google Calendar connection failed.');
        }

        return redirect(GoogleCalendarSettings::getUrl())
            ->with('google_calendar_status', 'connected');
    }

    protected function ensureProfessional(Request $request): void
    {
        $user = $request->user();

        if (! $user || (int) $user->user_type !== 3) {
            abort(403);
        }
    }
}
