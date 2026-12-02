<?php

declare(strict_types=1);

namespace Muni\Candados\Tests\Fixtures\App\Policies;

/**
 * Cumple (H-01) para un modelo con SoftDeletes: además de las seis
 * habilidades de siempre, las de la papelera.
 */
class PoliticaConPapelera extends PoliticaDeOtroModeloDePaquete
{
    public function restore(): bool
    {
        return false;
    }

    public function restoreAny(): bool
    {
        return false;
    }

    public function forceDelete(): bool
    {
        return false;
    }

    public function forceDeleteAny(): bool
    {
        return false;
    }
}
