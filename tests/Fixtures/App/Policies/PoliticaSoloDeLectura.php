<?php

declare(strict_types=1);

namespace Muni\Candados\Tests\Fixtures\App\Policies;

/**
 * No cumple (H-01): una policy registrada que solo sabe de lectura. Filament
 * consulta la policy solo si TIENE el método de la habilidad; para `create`,
 * `update`, `delete` y `deleteAny` cae a `Response::allow()`, así que un rol
 * de solo lectura puede crear, editar y borrar.
 */
class PoliticaSoloDeLectura
{
    public function viewAny(): bool
    {
        return true;
    }

    public function view(): bool
    {
        return true;
    }
}
