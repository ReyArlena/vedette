<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'password', 'receives_alerts'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'receives_alerts' => 'boolean',
        ];
    }

    /**
     * Every user is an administrator for now; there are no roles yet.
     */
    protected static function booted(): void
    {
        // API tokens are a polymorphic relation with no foreign key, so the
        // database cannot cascade them; remove them with the user.
        static::deleting(fn (User $user) => $user->tokens()->delete());
    }

    /**
     * @param  Builder<User>  $query
     */
    public function scopeReceivingAlerts(Builder $query): void
    {
        $query->where('receives_alerts', true);
    }

    /**
     * A fingerprint of the credentials, carried in magic links so that
     * changing the password or email invalidates every outstanding link.
     */
    public function magicLinkVersion(): string
    {
        return substr(hash_hmac('sha256', $this->password.'|'.$this->email, (string) config('app.key')), 0, 16);
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return true;
    }
}
