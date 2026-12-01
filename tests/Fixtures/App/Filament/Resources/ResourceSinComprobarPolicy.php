<?php

declare(strict_types=1);

namespace Muni\Candados\Tests\Fixtures\App\Filament\Resources;

use Filament\Resources\Resource;
use Muni\Candados\Tests\Fixtures\App\Models\ModeloDePaquete;

/**
 * Cumple sin policy: con `checkPolicyExistence(false)` Filament pregunta
 * directo a `Gate::inspect()`, que deniega toda habilidad no definida.
 * Falla cerrado, igual que el panel en modo estricto.
 */
class ResourceSinComprobarPolicy extends Resource
{
    protected static ?string $model = ModeloDePaquete::class;

    protected static bool $shouldCheckPolicyExistence = false;
}
