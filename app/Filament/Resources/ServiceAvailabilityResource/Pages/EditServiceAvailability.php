<?php

namespace App\Filament\Resources\ServiceAvailabilityResource\Pages;

use App\Filament\Resources\ServiceAvailabilityResource;
use App\Models\ServiceAvailability;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditServiceAvailability extends EditRecord
{
    protected static string $resource = ServiceAvailabilityResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make()
                ->before(function (ServiceAvailability $record) {
                    if ($record->hasActiveAppointments()) {
                        Notification::make()
                            ->danger()
                            ->title(__('web.booking.cannot_delete_availability_with_bookings'))
                            ->send();
                        $this->halt();
                    }
                }),
        ];
    }
}
