<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\Role;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthentication;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthenticationRecovery;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

#[Fillable(['name', 'email', 'password', 'role'])]
#[Hidden(['password', 'remember_token', 'telegram_chat_id', 'telegram_link_hash', 'telegram_link_expires_at'])]
class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, InteractsWithAppAuthentication, InteractsWithAppAuthenticationRecovery, LogsActivity, Notifiable;

    protected $attributes = ['role' => 'manager'];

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
            'role' => Role::class,
            'telegram_link_expires_at' => 'datetime',
            'blocked_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Значение пароля в журнал не попадает — только факт смены.
        static::updated(function (User $user) {
            if ($user->wasChanged('password')) {
                activity()->performedOn($user)->event('password_changed')->log('пароль изменён');
            }
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'email', 'role'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->blocked_at === null;
    }

    public function isBlocked(): bool
    {
        return $this->blocked_at !== null;
    }

    /** Сделка закрепляет сотрудника навсегда: удалить его нельзя, можно закрыть доступ. */
    public function hasDeals(): bool
    {
        return Deal::query()->where('manager_id', $this->id)->orWhere('created_by', $this->id)->exists();
    }

    public function getAppAuthenticationHolderName(): string
    {
        return $this->email;
    }

    public function hasMfaEnabled(): bool
    {
        return filled($this->app_authentication_secret);
    }

    public function isDirector(): bool
    {
        return $this->role === Role::Director;
    }

    public function isManager(): bool
    {
        return $this->role === Role::Manager;
    }

    public function isAdmin(): bool
    {
        return $this->role === Role::Admin;
    }
}
