<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Facades\Filament;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Auth;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    /**
     * Changing your own password would otherwise sign you out: the session
     * remembers a hash of the password it was started with. Keep the current
     * session valid, as Filament's own profile page does.
     */
    protected function afterSave(): void
    {
        if (! $this->record->is(auth()->user()) || ! $this->record->wasChanged('password')) {
            return;
        }

        $guard = Filament::getAuthGuard();

        Auth::guard($guard)->setUser($this->record);

        session()->put(['password_hash_'.$guard => $this->record->getAuthPassword()]);
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->label('Delete user')
                ->hidden(fn (User $record): bool => $record->is(auth()->user())),
        ];
    }
}
