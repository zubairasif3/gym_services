<?php

namespace App\Http\Controllers;

use App\Models\GoogleCalendarConnection;
use App\Services\GoogleCalendar\GoogleCalendarSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GoogleCalendarWebhookController extends Controller
{
    public function __invoke(Request $request, GoogleCalendarSyncService $sync): JsonResponse
    {
        $channelId = $request->header('X-Goog-Channel-ID');
        $resourceId = $request->header('X-Goog-Resource-ID');
        $token = $request->header('X-Goog-Channel-Token');

        if (! is_string($channelId) || $channelId === ''
            || ! is_string($resourceId) || $resourceId === ''
            || ! is_string($token) || $token === '') {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $connection = GoogleCalendarConnection::query()
            ->where('webhook_channel_id', $channelId)
            ->where('webhook_resource_id', $resourceId)
            ->where('webhook_token', $token)
            ->first();

        if (! $connection) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $state = $request->header('X-Goog-Resource-State');

        if ($state === 'sync') {
            return response()->json(['ok' => true]);
        }

        if (in_array($state, ['exists', 'update'], true)) {
            $sync->pullEvents($connection);
        }

        return response()->json(['ok' => true]);
    }
}
