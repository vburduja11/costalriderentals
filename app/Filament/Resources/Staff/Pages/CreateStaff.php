<?php

namespace App\Filament\Resources\Staff\Pages;

use App\Filament\Resources\Staff\StaffResource;
use App\Models\User;
use App\Notifications\StaffInvitation;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreateStaff extends CreateRecord
{
    protected static string $resource = StaffResource::class;

    protected static ?string $title = 'Invite staff';

    protected static bool $canCreateAnother = false;

    /** @param  array<string, mixed>  $data */
    protected function handleRecordCreation(array $data): Model
    {
        $user = DB::transaction(function () use ($data) {
            // A random password nobody knows; they choose their own from the invite.
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Str::password(40),
            ]);
            $user->assignRole($data['role']);

            return $user;
        });

        /** @var User $by */
        $by = auth()->user();
        $user->notify(new StaffInvitation($by->name));

        return $user;
    }

    protected function getCreatedNotificationTitle(): string
    {
        return 'Invitation sent.';
    }

    protected function getRedirectUrl(): string
    {
        return StaffResource::getUrl();
    }
}
