<?php

namespace App\Filament\Resources\UserResource\Pages;

use Filament\Actions;
use Illuminate\Database\Eloquent\Model;
use App\Filament\Resources\UserResource;
use App\Models\UserProfile;
use Filament\Resources\Pages\EditRecord;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\ViewAction::make(),
            Actions\DeleteAction::make(),
            Actions\RestoreAction::make(),
            Actions\ForceDeleteAction::make(),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (array_key_exists('email_verified_edit', $this->data)) {
            $data['email_verified_at'] = $this->data['email_verified_edit'] ? ($this->record->email_verified_at ?? now()) : null;
        }

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $profileData = $data['profile'] ?? null;
        unset($data['profile'], $data['email_verified'], $data['email_verified_edit']);

        if (is_array($profileData)) {
            if ($record->profile) {
                $record->profile->update($profileData);
            } else {
                $profileData['user_id'] = $record->id;
                UserProfile::create($profileData);
            }
        }

        $record->update($data);

        return $record;
    }
}
