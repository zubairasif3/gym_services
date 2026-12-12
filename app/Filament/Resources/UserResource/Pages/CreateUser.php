<?php

namespace App\Filament\Resources\UserResource\Pages;

use Filament\Actions;
use Illuminate\Database\Eloquent\Model;
use App\Filament\Resources\UserResource;
use App\Models\UserProfile;
use Filament\Resources\Pages\CreateRecord;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // Email Verified toggle defaults ON so Admin-created Professionals can log in immediately.
        $verified = (bool) ($this->data['email_verified'] ?? true);
        $data['email_verified_at'] = $verified ? now() : null;

        return $data;
    }

    protected function handleRecordCreation(array $data): Model
    {
        $profileData = $data['profile'] ?? [];
        unset($data['profile'], $data['email_verified'], $data['email_verified_edit']);

        $user = static::getModel()::create($data);

        $profileData['user_id'] = $user->id;
        UserProfile::create($profileData);

        return $user;
    }
}
