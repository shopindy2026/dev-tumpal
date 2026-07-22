<?php

namespace App\Filament\Platform\Pages\Concerns;

use App\Models\User;
use Filament\Notifications\Notification;
use UnitEnum;

trait InteractsWithPlatformAdmin
{
    public static function getNavigationGroup(): string|UnitEnum|null
    {
        $group = parent::getNavigationGroup();

        return is_string($group) ? __($group) : $group;
    }

    public static function getNavigationLabel(): string
    {
        return __(parent::getNavigationLabel());
    }

    protected function requirePlatformAdmin(): User
    {
        $user = auth()->user();

        abort_unless($user instanceof User && $user->isPlatformAdmin(), 403);

        return $user;
    }

    public static function shouldRegisterNavigation(): bool
    {
        return (static::$shouldRegisterNavigation ?? true)
            && auth()->check()
            && auth()->user()?->isPlatformAdmin();
    }

    public static function canAccess(): bool
    {
        return auth()->check() && auth()->user()?->isPlatformAdmin();
    }

    protected function dispatchSessionNotifications(): void
    {
        if (session()->has('status')) {
            Notification::make()
                ->success()
                ->title((string) session('status'))
                ->send();
        }

        if (session()->has('error')) {
            Notification::make()
                ->danger()
                ->title((string) session('error'))
                ->send();
        }
    }
}
