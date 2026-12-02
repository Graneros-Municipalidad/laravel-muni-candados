<?php

declare(strict_types=1);

namespace Muni\Candados\Tests\Fixtures\App\Policies;

/**
 * El `Gate::policy()` explícito que un sistema tiene que escribir a mano
 * cuando el modelo del Resource viene de un paquete: el autodescubrimiento
 * de Laravel nunca la encuentra sola.
 *
 * Cumple (H-01): tiene un método por cada habilidad que usan las páginas y
 * acciones por omisión de un Resource. Con solo `viewAny()` Filament
 * concedería editar y borrar a cualquiera que pueda listar.
 */
class PoliticaDeOtroModeloDePaquete
{
    public function viewAny(): bool
    {
        return true;
    }

    public function view(): bool
    {
        return true;
    }

    public function create(): bool
    {
        return false;
    }

    public function update(): bool
    {
        return false;
    }

    public function delete(): bool
    {
        return false;
    }

    public function deleteAny(): bool
    {
        return false;
    }
}
