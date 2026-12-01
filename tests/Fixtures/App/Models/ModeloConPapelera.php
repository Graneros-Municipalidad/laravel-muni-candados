<?php

declare(strict_types=1);

namespace Muni\Candados\Tests\Fixtures\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Un modelo con papelera: su Resource expone restaurar y borrar para
 * siempre, que también necesitan su método en la policy (H-01).
 */
class ModeloConPapelera extends Model
{
    use SoftDeletes;

    protected $table = 'modelos_con_papelera';

    protected $guarded = [];
}
