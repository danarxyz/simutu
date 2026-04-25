<?php

namespace App\Filament\Admin\Concerns;

use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

trait DirekturReadonly
{
    private static function isDirektur(): bool
    {
        return (bool) Auth::user()?->hasRole('direktur');
    }

    public static function getCreateAuthorizationResponse(): Response
    {
        return static::isDirektur() ? Response::deny() : parent::getCreateAuthorizationResponse();
    }

    public static function getEditAuthorizationResponse(Model $record): Response
    {
        return static::isDirektur() ? Response::deny() : parent::getEditAuthorizationResponse($record);
    }

    public static function getDeleteAuthorizationResponse(Model $record): Response
    {
        return static::isDirektur() ? Response::deny() : parent::getDeleteAuthorizationResponse($record);
    }

    public static function getDeleteAnyAuthorizationResponse(): Response
    {
        return static::isDirektur() ? Response::deny() : parent::getDeleteAnyAuthorizationResponse();
    }

    public static function getForceDeleteAuthorizationResponse(Model $record): Response
    {
        return static::isDirektur() ? Response::deny() : parent::getForceDeleteAuthorizationResponse($record);
    }

    public static function getForceDeleteAnyAuthorizationResponse(): Response
    {
        return static::isDirektur() ? Response::deny() : parent::getForceDeleteAnyAuthorizationResponse();
    }

    public static function getRestoreAuthorizationResponse(Model $record): Response
    {
        return static::isDirektur() ? Response::deny() : parent::getRestoreAuthorizationResponse($record);
    }

    public static function getRestoreAnyAuthorizationResponse(): Response
    {
        return static::isDirektur() ? Response::deny() : parent::getRestoreAnyAuthorizationResponse();
    }
}
