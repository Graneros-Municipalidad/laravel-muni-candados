<?php

declare(strict_types=1);

namespace Muni\Candados\Tests\Fixtures\App\Filament\Resources;

use Filament\Resources\Resource;
use Muni\Candados\Tests\Fixtures\App\Models\ModeloConPapelera;

/**
 * Resource de un modelo con SoftDeletes: el test decide qué policy le
 * registra (con o sin los métodos de la papelera).
 */
class ResourceConPapelera extends Resource
{
    protected static ?string $model = ModeloConPapelera::class;
}
