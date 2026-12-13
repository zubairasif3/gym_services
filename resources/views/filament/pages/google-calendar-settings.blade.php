<x-filament-panels::page>
    <div class="space-y-6">
        @php($connection = $this->connection())

        @if (! $this->isConfigured())
            <div class="rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-100">
                {{ __('admin.google_calendar.configuration_missing') }}
            </div>
        @elseif ($connection)
            <div class="flex flex-wrap items-center gap-3">
                <span class="inline-flex items-center rounded-full bg-emerald-100 px-3 py-1 text-sm font-medium text-emerald-800 dark:bg-emerald-900 dark:text-emerald-100">
                    {{ __('admin.google_calendar.connected') }}
                    @if ($connection->google_email)
                        <span class="ml-1 font-normal">{{ $connection->google_email }}</span>
                    @endif
                </span>
                <span class="text-sm text-gray-600 dark:text-gray-300">
                    {{ __('admin.google_calendar.last_synced') }}:
                    {{ $connection->last_synced_at
                        ? $connection->last_synced_at->timezone(config('app.timezone'))->format('M j, Y H:i')
                        : __('admin.google_calendar.never_synced') }}
                </span>
            </div>

            @if ($connection->last_error)
                <div class="rounded-xl border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-800 dark:bg-red-950 dark:text-red-100">
                    {{ $connection->last_error }}
                </div>
            @endif

            @if (session('google_calendar_error'))
                <div class="rounded-xl border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800">
                    {{ session('google_calendar_error') }}
                </div>
            @endif

            <form wire:submit="save" class="space-y-4">
                {{ $this->form }}

                <x-filament::button type="submit">
                    {{ __('admin.google_calendar.save') }}
                </x-filament::button>
            </form>
        @else
            <div class="flex flex-wrap items-center gap-3">
                <span class="inline-flex items-center rounded-full bg-gray-100 px-3 py-1 text-sm font-medium text-gray-700 dark:bg-gray-800 dark:text-gray-200">
                    {{ __('admin.google_calendar.not_connected') }}
                </span>
            </div>

            @if (session('google_calendar_error'))
                <div class="rounded-xl border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800">
                    {{ session('google_calendar_error') }}
                </div>
            @endif
        @endif
    </div>
</x-filament-panels::page>
