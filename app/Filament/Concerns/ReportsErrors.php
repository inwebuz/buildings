<?php

namespace App\Filament\Concerns;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/** Shows business errors as notifications and keeps the modal open. */
trait ReportsErrors
{
    protected static function attempt(Action $action, callable $callback, string $success): void
    {
        try {
            $callback();
        } catch (ValidationException|AuthorizationException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();
            $action->halt();
        }

        Notification::make()->success()->title($success)->send();
    }
}
