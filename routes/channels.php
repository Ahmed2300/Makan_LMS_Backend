<?php

use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('makan.{guard}.{id}', function ($user, string $guard, string $id): bool {
    $userGuard = method_exists($user, 'guardName') ? $user->guardName() : null;

    return $userGuard === $guard && (string) $user->getAuthIdentifier() === $id;
});

Broadcast::channel('App.Models.User.{id}', function ($user, $id): bool {
    return (string) $user->getAuthIdentifier() === (string) $id;
});
