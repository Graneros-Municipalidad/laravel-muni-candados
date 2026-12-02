<?php

declare(strict_types=1);

namespace Muni\Candados\Tests\Fixtures\App\Filament\Resources;

use Filament\Resources\Resource;
use Muni\Candados\Tests\Fixtures\App\Models\ModeloDePaquete;

/**
 * No cumple (H-01): sin policy y sobreescribiendo SOLO `canViewAny()`.
 * Antes el candado lo daba por bueno, pero `canView`, `canCreate`,
 * `canEdit`, `canDelete` y `canDeleteAny` siguen en `Response::allow()`:
 * quien entra a la lista puede editar y borrar.
 */
class ResourceSinPolicyConCanViewAnyPropio extends Resource
{
    protected static ?string $model = ModeloDePaquete::class;

    public static function canViewAny(): bool
    {
        return true;
    }
}
