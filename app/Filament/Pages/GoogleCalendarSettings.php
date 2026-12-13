<?php

namespace App\Filament\Pages;

use App\Models\GoogleCalendarConnection;
use App\Services\GoogleCalendar\GoogleCalendarClient;
use App\Services\GoogleCalendar\GoogleCalendarSyncService;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

class GoogleCalendarSettings extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-calendar';

    protected static string $view = 'filament.pages.google-calendar-settings';

    protected static ?string $slug = 'google-calendar';

    protected static ?int $navigationSort = 4;

    public ?array $data = [];

    public static function getNavigationLabel(): string
    {
        return __('admin.navigation.google_calendar');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('admin.navigation.appointments');
    }

    public function getTitle(): string|Htmlable
    {
        return __('admin.google_calendar.title');
    }

    public function getHeading(): string|Htmlable
    {
        return __('admin.google_calendar.heading');
    }

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        return $user && (int) $user->user_type === 3;
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    public function mount(): void
    {
        if (Filament::auth()->user()?->user_type !== 3) {
            abort(403, 'Only professionals can access this page.');
        }

        $connection = $this->connection();

        $this->form->fill($connection ? [
            'sync_enabled' => $connection->sync_enabled,
            'calendar_id' => $connection->calendar_id ?: 'primary',
            'sync_mode' => $connection->sync_mode ?: GoogleCalendarConnection::MODE_CONFIRMED_ONLY,
            'block_all_day_events' => $connection->block_all_day_events,
            'include_client_name' => $connection->include_client_name,
        ] : [
            'sync_enabled' => true,
            'calendar_id' => 'primary',
            'sync_mode' => GoogleCalendarConnection::MODE_CONFIRMED_ONLY,
            'block_all_day_events' => false,
            'include_client_name' => true,
        ]);
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make(__('admin.google_calendar.settings'))
                    ->visible(fn (): bool => $this->isConnected())
                    ->schema([
                        Forms\Components\Toggle::make('sync_enabled')
                            ->label(__('admin.google_calendar.sync_enabled'))
                            ->default(true),
                        Forms\Components\Select::make('calendar_id')
                            ->label(__('admin.google_calendar.calendar'))
                            ->options(fn (): array => $this->calendarOptions())
                            ->required()
                            ->default('primary'),
                        Forms\Components\Select::make('sync_mode')
                            ->label(__('admin.google_calendar.sync_mode'))
                            ->options([
                                GoogleCalendarConnection::MODE_CONFIRMED_ONLY => __('admin.google_calendar.sync_mode_confirmed'),
                                GoogleCalendarConnection::MODE_CONFIRMED_AND_PENDING => __('admin.google_calendar.sync_mode_pending'),
                            ])
                            ->required()
                            ->default(GoogleCalendarConnection::MODE_CONFIRMED_ONLY),
                        Forms\Components\Toggle::make('block_all_day_events')
                            ->label(__('admin.google_calendar.block_all_day'))
                            ->helperText(__('admin.google_calendar.block_all_day_help'))
                            ->default(false),
                        Forms\Components\Toggle::make('include_client_name')
                            ->label(__('admin.google_calendar.include_client_name'))
                            ->default(true),
                    ]),
            ])
            ->statePath('data');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('connect')
                ->label(__('admin.google_calendar.connect'))
                ->url(fn (): string => route('google-calendar.connect'))
                ->visible(fn (): bool => $this->isConfigured() && ! $this->isConnected()),
            Action::make('syncNow')
                ->label(__('admin.google_calendar.sync_now'))
                ->action(fn () => $this->syncNow())
                ->visible(fn (): bool => $this->isConnected()),
            Action::make('refreshCalendars')
                ->label(__('admin.google_calendar.refresh_calendars'))
                ->action(fn () => $this->refreshCalendars())
                ->visible(fn (): bool => $this->isConnected()),
            Action::make('disconnect')
                ->label(__('admin.google_calendar.disconnect'))
                ->color('danger')
                ->requiresConfirmation()
                ->modalDescription(__('admin.google_calendar.disconnect_confirm'))
                ->action(fn () => $this->disconnect())
                ->visible(fn (): bool => $this->isConnected()),
        ];
    }

    public function save(): void
    {
        $sync = app(GoogleCalendarSyncService::class);
        $connection = $this->connection();
        if (! $connection) {
            return;
        }

        $data = $this->form->getState();
        $previousCalendar = $connection->calendar_id;

        $connection->fill([
            'sync_enabled' => (bool) ($data['sync_enabled'] ?? false),
            'sync_mode' => $data['sync_mode'] ?? GoogleCalendarConnection::MODE_CONFIRMED_ONLY,
            'block_all_day_events' => (bool) ($data['block_all_day_events'] ?? false),
            'include_client_name' => (bool) ($data['include_client_name'] ?? false),
        ])->save();

        if (($data['calendar_id'] ?? $previousCalendar) !== $previousCalendar) {
            $sync->changeCalendar($connection->fresh(), (string) $data['calendar_id']);
        }

        Notification::make()
            ->title(__('admin.google_calendar.saved'))
            ->success()
            ->send();
    }

    public function syncNow(): void
    {
        $sync = app(GoogleCalendarSyncService::class);
        $connection = $this->connection();
        if (! $connection) {
            return;
        }

        $sync->pullEvents($connection);
        try {
            $sync->refreshAvailableCalendars($connection->fresh());
        } catch (\Throwable $e) {
            // Event pull already recorded last_error when the token or API failed.
        }
        $this->forgetCachedConnection();
        $connection->refresh();

        if ($connection->last_error) {
            Notification::make()
                ->title(__('admin.google_calendar.sync_failed'))
                ->body($connection->last_error)
                ->danger()
                ->send();

            return;
        }

        Notification::make()
            ->title(__('admin.google_calendar.synced'))
            ->success()
            ->send();
    }

    public function refreshCalendars(): void
    {
        $sync = app(GoogleCalendarSyncService::class);
        $connection = $this->connection();
        if (! $connection) {
            return;
        }

        try {
            $sync->refreshAvailableCalendars($connection);
            $this->forgetCachedConnection();

            Notification::make()
                ->title(__('admin.google_calendar.calendars_refreshed'))
                ->success()
                ->send();
        } catch (\Throwable $e) {
            $this->forgetCachedConnection();
            $fresh = $this->connection();

            Notification::make()
                ->title(__('admin.google_calendar.calendars_refresh_failed'))
                ->body($fresh?->last_error ?: $e->getMessage())
                ->danger()
                ->send();
        }
    }

    public function disconnect(): void
    {
        $sync = app(GoogleCalendarSyncService::class);
        $connection = $this->connection();
        if ($connection) {
            $sync->disconnect($connection);
        }

        Notification::make()
            ->title(__('admin.google_calendar.disconnected'))
            ->success()
            ->send();

        $this->redirect(static::getUrl());
    }

    public function isConfigured(): bool
    {
        return app(GoogleCalendarClient::class)->isConfigured();
    }

    public function isConnected(): bool
    {
        return $this->connection() !== null;
    }

    public function connection(): ?GoogleCalendarConnection
    {
        $user = Filament::auth()->user();

        return $user?->googleCalendarConnection;
    }

    protected function forgetCachedConnection(): void
    {
        Filament::auth()->user()?->unsetRelation('googleCalendarConnection');
    }

    /**
     * @return array<string, string>
     */
    protected function calendarOptions(): array
    {
        $options = [];

        foreach ($this->connection()?->available_calendars ?? [] as $calendar) {
            if (! empty($calendar['id'])) {
                $options[$calendar['id']] = $calendar['summary'] ?? $calendar['id'];
            }
        }

        if ($options === []) {
            $options['primary'] = 'Primary';
        }

        return $options;
    }
}
