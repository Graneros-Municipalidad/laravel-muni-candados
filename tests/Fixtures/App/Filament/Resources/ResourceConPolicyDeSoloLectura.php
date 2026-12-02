<?php

declare(strict_types=1);

namespace Muni\Candados\Tests\Fixtures\App\Filament\Resources;

use Filament\Resources\Resource;
use Muni\Candados\Tests\Fixtures\App\Models\ModeloDePaquete;

/**
 * No cumple (H-01): el test le registra `PoliticaSoloDeLectura`, que no
 * tiene `create`, `update`, `delete` ni `deleteAny`. Filament concede esas
 * habilidades por omisión.
 */
class ResourceConPolicyDeSoloLectura extends Resource
{
    protected static ?string $model = ModeloDePaquete::class;
}
