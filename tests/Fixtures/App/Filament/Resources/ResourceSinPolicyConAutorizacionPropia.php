<?php

declare(strict_types=1);

namespace Muni\Candados\Tests\Fixtures\App\Filament\Resources;

use Filament\Resources\Resource;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use Muni\Candados\Tests\Fixtures\App\Models\ModeloDePaquete;

/**
 * Cumple, aunque no tenga policy: autoriza a mano y a propósito cada
 * habilidad por donde Filament 5 de verdad pregunta. `canViewAny`, `canView`,
 * `canCreate` y `canEdit` se respetan como sobreescritura; borrar no:
 * `DeleteAction` y `DeleteBulkAction` llaman a `getDelete*AuthorizationResponse()`
 * directo, así que es eso lo que hay que sobreescribir.
 */
class ResourceSinPolicyConAutorizacionPropia extends Resource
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

    public static function getDeleteAuthorizationResponse(Model $record): Response
    {
        return Response::deny();
    }

    public static function getDeleteAnyAuthorizationResponse(): Response
    {
        return Response::deny();
    }
}
