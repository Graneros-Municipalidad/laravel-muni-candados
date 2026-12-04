<?php

declare(strict_types=1);

namespace Muni\Candados\Tests\Fixtures\App\Filament\Resources;

use Filament\Resources\Resource;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use Muni\Candados\Tests\Fixtures\App\Models\ModeloDePaquete;

/**
 * No cumple (H-01): todo autorizado a mano salvo borrar, que «autoriza» con
 * `canDelete()`. En Filament 5 `DeleteAction` no llama a `canDelete()`: usa
 * `getDeleteAuthorizationResponse()`, que sin policy concede.
 */
class ResourceConSoloCanDelete extends Resource
{
    protected static ?string $model = ModeloDePaquete::class;

    public static function canViewAny(): bool
    {
        return true;
    }

    public static function canView(Model $record): bool
    {
        return true;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getDeleteAnyAuthorizationResponse(): Response
    {
        return Response::deny();
    }
}
