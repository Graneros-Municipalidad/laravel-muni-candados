# Plan candados-h01-h03 — falsos verdes H-01, H-02, H-03 en laravel-muni-candados

Rama: `bugfix/claude-candados-h01-h03-20261201` desde `origin/develop` @ `b975e15`.
Origen: auditoría `/home/cesar/Dev/reports/personal/auditoria-hefesto-hefesto-laravel-candados-20261201.md`
(paquete gemelo de Hefesto; su línea 28 dice que el municipal tiene las mismas líneas). Es un **arreglo de
seguridad de candados existentes**: no se agregan candados nuevos, no se toca H-04..H-12.

Stack real (composer.json): PHP ^8.4, laravel/framework ^13, pestphp/pest ^4, filament/filament ^5.10 (dev;
`composer.lock` e instalado en el worktree: **v5.12.4**; el `vendor/` del checkout principal está viejo en 5.10.3, no usarlo de referencia), phpstan nivel 8 sin baseline (`phpstan.neon`, solo `src/`). Comandos del repo: `Makefile`.

`S=/home/cesar/.claude/skills/minimax-con-arquitecto-claude/scripts` en todos los comandos de abajo.

## Diagnóstico

Confirmado con lectura del código de este repo (no del gemelo):

### H-01 `src/Candados/NingunResourceSinAutorizacion.php`
- `:82` `if (Gate::getPolicyFor($modelo) !== null) { continue; }`: basta que exista una policy, tenga o no los
  métodos de cada habilidad.
- `:86` y `:130-139` `declaraSuPropioCanViewAny()`: basta sobreescribir `canViewAny()`.
- Por qué es un hueco (Filament v5.12.4): `vendor/filament/filament/src/helpers.php:62` (`get_authorization_response`)
  solo consulta la policy si `method_exists($policy, $accion)`; si no, y el panel no es estricto, termina en
  `Response::allow()` (`helpers.php:92`). Una policy con solo `viewAny()` (como la fixture «que cumple»
  `tests/Fixtures/App/Policies/PoliticaDeOtroModeloDePaquete.php:14`) deja editar y borrar a quien puede listar.
- Qué sobreescritura del Resource respeta Filament 5.12 (`Resources/Resource/Concerns/HasAuthorization.php`):
  `getCreate/Edit/ViewAuthorizationResponse()` pasan por `getAuthorizationResponseUsingMethodOverride()` (`:72-101`,
  `:133-141`, `:183-186`), así que `canCreate()`, `canEdit()` y `canView()` sobreescritos SÍ se respetan;
  `canViewAny()` gobierna el acceso vía `canAccess()`. Pero `getDelete/DeleteAny/ForceDelete/ForceDeleteAny/
  Restore/RestoreAnyAuthorizationResponse()` (`:143-181`) van directo a `getAuthorizationResponse()`, y las
  acciones las usan directo (`Resources/Pages/Page.php:454-464`): sobreescribir `canDelete()` NO protege borrar.
- Salidas que fallan cerrado y son legítimas: `->strictAuthorization()` en el panel (`Panel/Concerns/HasAuth.php:715-722`;
  Filament lanza `LogicException`, `helpers.php:66-77`) y `checkPolicyExistence(false)` en el Resource
  (`$shouldCheckPolicyExistence = false`: va a `Gate::inspect()`, `helpers.php:41-57`, que deniega lo no definido).

### H-02 `src/Candados/SeedersSinCredencialesEnProduccion.php`
- `:26` `SIEMBRA = 'Hash::make('` y `:56` (sin esa cadena el seeder se salta): no ve `User::factory()->create()`
  (el `DatabaseSeeder` por omisión de Laravel 11+), `bcrypt(`, `'password' => 'claro'` con cast `hashed`, ni
  `DB::table('users')->insert([... 'password' => ...])`.
- `:31` `GUARDIAS` y `:116-129` `posicionDeLaGuardia()`: la guardia es la mera PRESENCIA de la cadena
  `environment('production')`/`isProduction()`, en cualquier sentido: vale invertida
  (`if (app()->environment('production')) { siembra }`), dentro de un comentario o un docblock.
- `:86` (forma) usa la misma `SIEMBRA` y la misma guardia por presencia.
- Formas reales que deben seguir en verde (barrido de `~/Dev/muni/*/database/seeders`): `if (app()->environment('production')) { $this->command?->warn(...); return; }`,
  `if (app()->isProduction() || ! app()->environment(['local', 'testing'])) { return; }`, el mismo con `throw`,
  `if (! app()->environment('production')) { $this->sembrarUsuariosDemo(...); }` con el `Hash::make` en un método
  privado definido DESPUÉS, `if (! app()->isProduction() && app()->environment([...])) {`,
  `if (! app()->environment('testing', 'production')) {`.

### H-03 `src/Candados/NadieEmiteCookieDeRecordar.php`
- `:26-31` `PATRONES`: solo `remember:\s*true`, `->boolean('remember')` y `attempt(` con primer argumento
  `$variable` seguido de coma. No ven `Auth::login($u, true)`, `auth()->login($u, true)`,
  `Auth::loginUsingId($id, true)`, `Auth::attempt([...], …)` (array literal), `Auth::attempt($this->only([...]), $this->remember)`
  (el `LoginForm` de Breeze), `remember: $variable`, ni `attemptWhen(..., ..., true)`.
- `:56` aplica las regex sobre el texto crudo: un comentario con `Auth::attempt($c, true)` da rojo falso.
- `:71` solo `app/` y `routes/`: no recorre `resources/views` (componentes Volt `*.blade.php` con PHP).

## Patrones de diseño (Refactoring Guru)

- ¿La solución amerita un patrón de diseño? **No**: son tres arreglos de causa en tres candados independientes
  (reglas de detección más precisas); no hay tres variantes de un mismo comportamiento ni acoplamiento probado que
  justifique introducir una abstracción. Un arreglo de causa no es un patrón.

## Reglas para el constructor (todas las tareas)

- Los archivos de test y fixtures de cada tarea van **byte a byte** como están en este plan. No se editan para
  que pasen: si un test de aceptación parece imposible, se escribe `bloqueo.md` con el motivo y se para.
- Solo se tocan los archivos listados en cada tarea, más `CHANGELOG.md` (entrada bajo `[Sin publicar]`, Tarea
  final). Nada en `tests/Fixtures/NoCumple/` ni `tests/Fixtures/Cumple/` cambia.
- Sin dependencias nuevas en `composer.json` (nada de `nikic/php-parser`): el tokenizador es `token_get_all()`
  de PHP (`ext-tokenizer`, ya presente).
- Cada tarea: primero `verificar.sh ... --rojo` con el comando de la tarea (tras copiar los tests), luego el
  código, luego el mismo comando en verde; commit local por tarea con
  `git -c core.fsmonitor= commit --only -- <rutas>`, mensaje en español, **sin** líneas `Co-Authored-By` ni
  atribución a IA.
- PHPStan nivel 8 sin baseline y sin `@phpstan-ignore` nuevos en `src/`.
- Todo comando de la suite completa o de PHPStan va con `/home/cesar/bin/carga-segura`.
- Prohibido exportar o pasar `CARGA_MAX_*` (ni ninguna variable que afloje `carga-segura`).
- Entorno: el worktree ya tiene `vendor/` y el descubrimiento de paquetes de Testbench hecho
  (`./vendor/bin/testbench package:discover`; sin eso Filament no se registra y 11 tests de la base fallan con
  «Target class [filament] does not exist»). Base medida por el arquitecto: `./vendor/bin/pest` → 132 passed. Si
  ese error aparece, correr ese comando (no toca archivos versionados) y seguir.

## Tarea 1 — H-01: exigir cada habilidad, no solo que exista una policy

**Archivos:**
- `src/Candados/NingunResourceSinAutorizacion.php` (código).
- Fixtures (texto literal abajo): `tests/Fixtures/App/Policies/PoliticaDeOtroModeloDePaquete.php` (reemplazo),
  `tests/Fixtures/App/Policies/PoliticaSoloDeLectura.php` (nuevo), `tests/Fixtures/App/Policies/PoliticaConPapelera.php`
  (nuevo), `tests/Fixtures/App/Models/ModeloConPapelera.php` (nuevo),
  `tests/Fixtures/App/Filament/Resources/ResourceConPolicyDeSoloLectura.php` (nuevo),
  `tests/Fixtures/App/Filament/Resources/ResourceConPapelera.php` (nuevo),
  `tests/Fixtures/App/Filament/Resources/ResourceSinPolicyConAutorizacionPropia.php` (nuevo),
  `tests/Fixtures/App/Filament/Resources/ResourceConSoloCanDelete.php` (nuevo),
  `tests/Fixtures/App/Filament/Resources/ResourceSinComprobarPolicy.php` (nuevo),
  `tests/Fixtures/App/Filament/Resources/ResourceSinPolicyConCanViewAnyPropio.php` (reemplazo: solo cambia el
  docblock; ahora es el caso que NO cumple).
- Test: `tests/Candados/NingunResourceSinAutorizacionTest.php` (reemplazo completo, literal abajo).

**Contrato del candado (lo que hay que implementar):**
- Habilidades base, en este orden, con los métodos del Resource que, sobreescritos, la cubren a mano (cualquiera
  de la lista basta):
  - `viewAny` → `canViewAny`, `getViewAnyAuthorizationResponse`
  - `view` → `canView`, `getViewAuthorizationResponse`
  - `create` → `canCreate`, `getCreateAuthorizationResponse`
  - `update` → `canEdit`, `getEditAuthorizationResponse`
  - `delete` → `getDeleteAuthorizationResponse` (**no** `canDelete`: Filament 5.12 no lo consulta)
  - `deleteAny` → `getDeleteAnyAuthorizationResponse` (**no** `canDeleteAny`)
- Si el modelo usa `Illuminate\Database\Eloquent\SoftDeletes` (`in_array(SoftDeletes::class, class_uses_recursive($modelo), true)`),
  además: `restore` → `getRestoreAuthorizationResponse`, `restoreAny` → `getRestoreAnyAuthorizationResponse`,
  `forceDelete` → `getForceDeleteAuthorizationResponse`, `forceDeleteAny` → `getForceDeleteAnyAuthorizationResponse`
  (tampoco los `can*` de esas cuatro).
- Un Resource que sobreescribe `getAuthorizationResponse` cubre todas sus habilidades.
- Por cada panel de `Filament::getPanels()`: si `$panel->isAuthorizationStrict()` es `true`, sus Resources se
  dan por cubiertos (Filament falla cerrado) y se pasa al siguiente panel.
- Por cada Resource (mantener el `class_exists` de hoy): si `$resourceClase::shouldCheckPolicyExistence()` es
  `false`, se da por cubierto (falla cerrado vía `Gate::inspect`). Si no, una habilidad está cubierta si
  `($policy = Gate::getPolicyFor($modelo)) !== null && method_exists($policy, $habilidad)`, **o** si el Resource
  declara uno de sus métodos de la lista (misma técnica de hoy: `method_exists` + `ReflectionMethod::getDeclaringClass()`
  distinto de `Filament\Resources\Resource`; generalizar `declaraSuPropioCanViewAny` a
  `declaraSuPropio(string $resourceClase, string $metodo): bool`).
- Si falta alguna, una línea de fallo por Resource que nombre: la clase del Resource, la clase del modelo, la
  policy resuelta (su clase) o «ninguna policy», y **solo** las habilidades que faltan (nombres exactos de arriba,
  separados por coma); y que diga que sin el método Filament concede (`Response::allow()`) y que el arreglo es
  agregar los métodos a la policy, sobreescribir `get<Habilidad>AuthorizationResponse()` (o `canViewAny/canView/
  canCreate/canEdit` para esas cuatro) o activar `->strictAuthorization()` en el panel. No nombrar una habilidad cubierta (el test lo comprueba con
  `\bviewAny\b`; ojo: «canViewAny» no calza con esa regex, «viewAny» suelto sí).
- La aserción final sigue siendo `Assert::assertSame([], $fallos, ...)` (corre siempre, también sin Resources).
- `lasPoliticasExactasEstanRegistradas()` no cambia.
- Actualizar el docblock de la clase (`:14-41`) con la regla nueva.

**Verificación (literal):**
1. Rojo, tras copiar fixtures y test y antes de tocar `src/`:
   `bash $S/verificar.sh candados-h01-h03 1 --rojo 'XDEBUG_MODE=off ./vendor/bin/pest tests/Candados/NingunResourceSinAutorizacionTest.php'`
   Rojo medido por el arquitecto sobre `b975e15` (5 failed, 10 passed): «detecta una policy registrada a la que
   le faltan …» («el candado dio verde a una policy sin update ni delete»), «detecta un Resource sin policy que
   solo sobreescribe canViewAny()» (`AssertionFailedError not thrown`), «con SoftDeletes, exige también …»
   («falta nombrar «restore»»), «detecta un Resource que solo «autoriza» borrar con canDelete()» («el candado
   dio verde a un canDelete() que DeleteAction nunca consulta») y «pasa con un Resource en
   checkPolicyExistence(false)» (el candado de hoy lo marca «sin autorización real»). «pasa con un panel en strictAuthorization()» pasa hoy (ambos Resources usan
   `ModeloDePaquete`, que tiene policy) y tiene que SEGUIR pasando con la regla nueva: es la que obliga a respetar
   el modo estricto.
2. Verde: `bash $S/verificar.sh candados-h01-h03 1 'XDEBUG_MODE=off ./vendor/bin/pest tests/Candados/NingunResourceSinAutorizacionTest.php'` → exit 0.

**Criterios de aceptación:** los 15 tests del archivo en verde; los cinco rojos de arriba pasan por el código y
no por cambiar el test; ningún otro test del repo cambia de verde a rojo (se mide en la Tarea final).

### Archivos literales de la Tarea 1

#### `tests/Fixtures/App/Policies/PoliticaDeOtroModeloDePaquete.php`

````php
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
````

#### `tests/Fixtures/App/Policies/PoliticaSoloDeLectura.php`

````php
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
````

#### `tests/Fixtures/App/Policies/PoliticaConPapelera.php`

````php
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
````

#### `tests/Fixtures/App/Models/ModeloConPapelera.php`

````php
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
````

#### `tests/Fixtures/App/Filament/Resources/ResourceConPolicyDeSoloLectura.php`

````php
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
````

#### `tests/Fixtures/App/Filament/Resources/ResourceConPapelera.php`

````php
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
````

#### `tests/Fixtures/App/Filament/Resources/ResourceSinPolicyConAutorizacionPropia.php`

````php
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
````

#### `tests/Fixtures/App/Filament/Resources/ResourceConSoloCanDelete.php`

````php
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
````

#### `tests/Fixtures/App/Filament/Resources/ResourceSinComprobarPolicy.php`

````php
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
````

#### `tests/Fixtures/App/Filament/Resources/ResourceSinPolicyConCanViewAnyPropio.php`

````php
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
````

#### `tests/Candados/NingunResourceSinAutorizacionTest.php`

````php
<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Illuminate\Support\Facades\Gate;
use Muni\Candados\Candados\NingunResourceSinAutorizacion;
use Muni\Candados\Tests\Fixtures\App\Filament\Resources\ResourceConPapelera;
use Muni\Candados\Tests\Fixtures\App\Filament\Resources\ResourceConSoloCanDelete;
use Muni\Candados\Tests\Fixtures\App\Filament\Resources\ResourceConPolicyDeSoloLectura;
use Muni\Candados\Tests\Fixtures\App\Filament\Resources\ResourceConPolicyRegistrada;
use Muni\Candados\Tests\Fixtures\App\Filament\Resources\ResourceSinPolicyConCanViewAnyPropio;
use Muni\Candados\Tests\Fixtures\App\Filament\Resources\ResourceSinComprobarPolicy;
use Muni\Candados\Tests\Fixtures\App\Filament\Resources\ResourceSinPolicyConAutorizacionPropia;
use Muni\Candados\Tests\Fixtures\App\Filament\Resources\ResourceSinPolicyNiCanViewAny;
use Muni\Candados\Tests\Fixtures\App\Models\ModeloConPapelera;
use Muni\Candados\Tests\Fixtures\App\Models\ModeloDePaquete;
use Muni\Candados\Tests\Fixtures\App\Models\OtroModeloDePaquete;
use Muni\Candados\Tests\Fixtures\App\Policies\PoliticaConPapelera;
use Muni\Candados\Tests\Fixtures\App\Policies\PoliticaDeOtroModeloDePaquete;
use Muni\Candados\Tests\Fixtures\App\Policies\PoliticaSoloDeLectura;
use PHPUnit\Framework\AssertionFailedError;

/**
 * El agujero real: una policy que existe pero que Filament nunca consulta
 * porque el modelo del Resource no vive en `App\Models`, y sin modo estricto
 * la ausencia de policy CONCEDE en vez de denegar (helpers.php:60-95 de
 * filament/filament). Y el mismo agujero por habilidad (H-01): Filament solo
 * consulta la policy si TIENE el método de esa habilidad; si no, concede.
 * Los Resources de abajo son fixtures —no texto de `tests/Fixtures/Cumple` o
 * `NoCumple`— porque este candado no lee archivos: barre `Filament::getPanels()`.
 */
it('pasa cuando el Resource tiene una policy registrada con todas sus habilidades', function (): void {
    Gate::policy(OtroModeloDePaquete::class, PoliticaDeOtroModeloDePaquete::class);
    Filament::getCurrentOrDefaultPanel()->resources([ResourceConPolicyRegistrada::class]);

    (new NingunResourceSinAutorizacion)->todoResourceAutorizaDeVerdad();
});

it('detecta un Resource sin policy y sin canViewAny propio, nombrando el Resource y el modelo', function (): void {
    Filament::getCurrentOrDefaultPanel()->resources([ResourceSinPolicyNiCanViewAny::class]);

    try {
        (new NingunResourceSinAutorizacion)->todoResourceAutorizaDeVerdad();
        test()->fail('el candado no detectó el Resource sin autorización');
    } catch (AssertionFailedError $falla) {
        $mensaje = $falla->getMessage();

        expect(str_contains($mensaje, ResourceSinPolicyNiCanViewAny::class))->toBeTrue($mensaje);
        expect(str_contains($mensaje, ModeloDePaquete::class))->toBeTrue($mensaje);
    }
});

it('pasa cuando el Resource no tiene policy pero autoriza a mano cada habilidad por donde Filament pregunta', function (): void {
    Filament::getCurrentOrDefaultPanel()->resources([ResourceSinPolicyConAutorizacionPropia::class]);

    (new NingunResourceSinAutorizacion)->todoResourceAutorizaDeVerdad();
});

it('no marca en rojo un panel sin Resources', function (): void {
    (new NingunResourceSinAutorizacion)->todoResourceAutorizaDeVerdad();
});

// --- H-01: la policy existe pero le faltan habilidades ----------------------

it('Filament concede editar y borrar cuando la policy registrada no tiene esos métodos (por eso el candado)', function (): void {
    Gate::policy(ModeloDePaquete::class, PoliticaSoloDeLectura::class);

    expect(ResourceConPolicyDeSoloLectura::canEdit(new ModeloDePaquete))->toBeTrue()
        ->and(ResourceConPolicyDeSoloLectura::canDelete(new ModeloDePaquete))->toBeTrue()
        ->and(ResourceConPolicyDeSoloLectura::canCreate())->toBeTrue();
});

it('detecta una policy registrada a la que le faltan create, update, delete y deleteAny, nombrándolas', function (): void {
    Gate::policy(ModeloDePaquete::class, PoliticaSoloDeLectura::class);
    Filament::getCurrentOrDefaultPanel()->resources([ResourceConPolicyDeSoloLectura::class]);

    try {
        (new NingunResourceSinAutorizacion)->todoResourceAutorizaDeVerdad();
        test()->fail('el candado dio verde a una policy sin update ni delete: Filament concede editar y borrar');
    } catch (AssertionFailedError $falla) {
        $mensaje = $falla->getMessage();

        expect(str_contains($mensaje, ResourceConPolicyDeSoloLectura::class))->toBeTrue($mensaje);
        expect(str_contains($mensaje, ModeloDePaquete::class))->toBeTrue($mensaje);

        foreach (['create', 'update', 'delete', 'deleteAny'] as $habilidad) {
            expect(preg_match('/\b'.$habilidad.'\b/', $mensaje))->toBe(1, "falta nombrar «{$habilidad}»: {$mensaje}");
        }

        expect(preg_match('/\bviewAny\b/', $mensaje))->toBe(0, "viewAny está cubierta y no debería nombrarse: {$mensaje}");
    }
});

it('detecta un Resource sin policy que solo sobreescribe canViewAny(): canEdit y canDelete siguen concediendo', function (): void {
    Filament::getCurrentOrDefaultPanel()->resources([ResourceSinPolicyConCanViewAnyPropio::class]);

    expect(fn () => (new NingunResourceSinAutorizacion)->todoResourceAutorizaDeVerdad())
        ->toThrow(AssertionFailedError::class, ResourceSinPolicyConCanViewAnyPropio::class);
});

it('con SoftDeletes, exige también restore, restoreAny, forceDelete y forceDeleteAny', function (): void {
    Gate::policy(ModeloConPapelera::class, PoliticaDeOtroModeloDePaquete::class);
    Filament::getCurrentOrDefaultPanel()->resources([ResourceConPapelera::class]);

    try {
        (new NingunResourceSinAutorizacion)->todoResourceAutorizaDeVerdad();
        test()->fail('el candado dio verde a un modelo con papelera cuya policy no sabe restaurar ni borrar para siempre');
    } catch (AssertionFailedError $falla) {
        $mensaje = $falla->getMessage();

        foreach (['restore', 'restoreAny', 'forceDelete', 'forceDeleteAny'] as $habilidad) {
            expect(preg_match('/\b'.$habilidad.'\b/', $mensaje))->toBe(1, "falta nombrar «{$habilidad}»: {$mensaje}");
        }
    }
});

it('con SoftDeletes, pasa cuando la policy tiene también los métodos de la papelera', function (): void {
    Gate::policy(ModeloConPapelera::class, PoliticaConPapelera::class);
    Filament::getCurrentOrDefaultPanel()->resources([ResourceConPapelera::class]);

    (new NingunResourceSinAutorizacion)->todoResourceAutorizaDeVerdad();
});

it('pasa con un panel en strictAuthorization(): Filament falla cerrado ante el método que falta', function (): void {
    Filament::getCurrentOrDefaultPanel()
        ->strictAuthorization()
        ->resources([ResourceSinPolicyNiCanViewAny::class, ResourceConPolicyDeSoloLectura::class]);
    Gate::policy(ModeloDePaquete::class, PoliticaSoloDeLectura::class);

    (new NingunResourceSinAutorizacion)->todoResourceAutorizaDeVerdad();
});

it('Filament no consulta canDelete() para borrar: usa getDeleteAuthorizationResponse() (por eso no cubre)', function (): void {
    expect(ResourceConSoloCanDelete::canDelete(new ModeloDePaquete))->toBeFalse()
        ->and(ResourceConSoloCanDelete::getDeleteAuthorizationResponse(new ModeloDePaquete)->allowed())->toBeTrue();
});

it('detecta un Resource que solo «autoriza» borrar con canDelete(), nombrando solo delete', function (): void {
    Filament::getCurrentOrDefaultPanel()->resources([ResourceConSoloCanDelete::class]);

    try {
        (new NingunResourceSinAutorizacion)->todoResourceAutorizaDeVerdad();
        test()->fail('el candado dio verde a un canDelete() que DeleteAction nunca consulta');
    } catch (AssertionFailedError $falla) {
        $mensaje = $falla->getMessage();

        expect(str_contains($mensaje, ResourceConSoloCanDelete::class))->toBeTrue($mensaje);
        expect(preg_match('/\bdelete\b/', $mensaje))->toBe(1, "falta nombrar «delete»: {$mensaje}");
        expect(preg_match('/\bdeleteAny\b/', $mensaje))->toBe(0, "deleteAny está cubierta: {$mensaje}");
        expect(preg_match('/\bupdate\b/', $mensaje))->toBe(0, "update está cubierta: {$mensaje}");
    }
});

it('pasa con un Resource en checkPolicyExistence(false): Gate deniega lo no definido', function (): void {
    Filament::getCurrentOrDefaultPanel()->resources([ResourceSinComprobarPolicy::class]);

    expect(ResourceSinComprobarPolicy::canEdit(new ModeloDePaquete))->toBeFalse()
        ->and(ResourceSinComprobarPolicy::getDeleteAuthorizationResponse(new ModeloDePaquete)->allowed())->toBeFalse();

    (new NingunResourceSinAutorizacion)->todoResourceAutorizaDeVerdad();
});

// --- Lista explícita opcional: modelo => policy exacta ---------------------

it('con lista explícita, pasa cuando el modelo resuelve a la policy exacta esperada', function (): void {
    Gate::policy(OtroModeloDePaquete::class, PoliticaDeOtroModeloDePaquete::class);

    (new NingunResourceSinAutorizacion(politicasExactas: [
        OtroModeloDePaquete::class => PoliticaDeOtroModeloDePaquete::class,
    ]))->lasPoliticasExactasEstanRegistradas();
});

it('con lista explícita, detecta un modelo que no resuelve a ninguna policy', function (): void {
    expect(fn () => (new NingunResourceSinAutorizacion(politicasExactas: [
        ModeloDePaquete::class => PoliticaDeOtroModeloDePaquete::class,
    ]))->lasPoliticasExactasEstanRegistradas())
        ->toThrow(AssertionFailedError::class, ModeloDePaquete::class);
});
````

## Tarea 2 — H-02: reconocer más formas de sembrar y validar la guardia por su sentido

**Archivos:**
- `src/Candados/SeedersSinCredencialesEnProduccion.php` (código).
- Test: `tests/Candados/SeedersSinCredencialesEnProduccionTest.php` (reemplazo completo, literal abajo; los cinco
  tests existentes quedan idénticos, se agregan dos con datasets).

**Contrato del candado (lo que hay que implementar):**
- Todo el análisis se hace sobre el código **sin comentarios**: `token_get_all()`, reemplazando cada `T_COMMENT` y
  `T_DOC_COMMENT` por espacios de la misma longitud (así los desplazamientos siguen comparables) y conservando el
  resto del texto tal cual.
- **Siembra** = la primera coincidencia (menor desplazamiento) de cualquiera de estas regex:
  - `/Hash::make\s*\(/`
  - `/\bbcrypt\s*\(/`
  - `/['"]password['"]\s*=>/`
  - `/\b(?:<modelos>)::factory\s*\(/`, con `<modelos>` = `User`, `Usuario` y, si el contenedor tiene `config` y
    `config('auth.providers.users.model')` es un string no vacío, su `class_basename()`; cada nombre con
    `preg_quote()`, sin duplicados.
  Un seeder sin ninguna siembra no interesa (igual que hoy).
- **Llamada que mira producción** (regex sobre el código sin comentarios):
  `(?:\\?(?:Illuminate\\Support\\Facades\\)?App::|app\(\)\s*->\s*|\$this->app\s*->\s*|\$app\s*->\s*)(?:environment\s*\([^)]*['"]production['"][^)]*\)|isProduction\s*\(\s*\))`
  (`environment()` sin `'production'` entre sus argumentos NO cuenta).
- **Guardias**: por cada `\bif\s*\(`, tomar la condición balanceando paréntesis. Si la condición no contiene una
  llamada que mira producción, se ignora. Si la contiene:
  - **negada** (la primera llamada que mira producción de la condición va precedida, ignorando espacios, por `!`):
    su cuerpo es el bloque `{…}` que sigue (balanceando llaves). Su **cobertura** es ese bloque más el cuerpo de
    cada método `function <m>(…) {…}` del mismo archivo llamado como `$this-><m>(` dentro del bloque. Es una
    guardia válida solo si su cobertura contiene al menos una siembra (un `if (! …)` que no envuelve ninguna
    siembra no protege nada y no cuenta);
  - **no negada**: el cuerpo es el bloque `{…}` que sigue a la condición (balanceando llaves) o, sin llaves, el
    texto hasta el siguiente `;`. Si el cuerpo contiene una siembra → **guardia invertida**. Si no, y contiene
    `\breturn\b` o `\bthrow\b` → **salida temprana** válida; cubre toda siembra cuyo desplazamiento sea mayor
    que el del `if`. Si no tiene ninguna de las dos cosas, se ignora.
- Una siembra está **cubierta** si está después de una salida temprana válida o dentro de la cobertura de una
  guardia negada válida.
- `ningunSeederSiembraCredencialesSinExcluirProduccion()`: un seeder con siembra va a la lista de fallos si tiene
  alguna guardia invertida **o** no tiene ninguna guardia válida. Mensaje: el mismo de hoy
  (`'siembran credenciales también en producción: '.implode(', ', $nombres)`); se permite agregar entre
  paréntesis el motivo tras el nombre (p. ej. `CuentasSeeder.php (guardia invertida)`) siempre que el nombre del
  archivo siga apareciendo y el test existente `'... producción: SinGuardiaSeeder.php'` siga pasando.
- `laGuardiaDeEntornoVaAntesDeLaPrimeraContrasena()`: un seeder va a la lista si alguna de sus siembras (todas
  las coincidencias, no solo la primera) no está cubierta. Mensaje sin cambios
  (`'<archivo>: siembra una contraseña antes de mirar el entorno'`). La aserción final sigue incondicional.
- Constantes `SIEMBRA`/`GUARDIAS` se reemplazan por las nuevas; actualizar el docblock de la clase.

**Verificación (literal):**
1. Rojo, tras copiar el test y antes de tocar `src/`:
   `bash $S/verificar.sh candados-h01-h03 2 --rojo 'XDEBUG_MODE=off ./vendor/bin/pest tests/Candados/SeedersSinCredencialesEnProduccionTest.php'`
   Rojo medido por el arquitecto sobre `b975e15` (12 failed, 11 passed): los 11 casos de «detecta credenciales
   sembradas sin excluir producción» y «detecta la siembra que queda fuera del if negado…» (todos
   `AssertionFailedError not thrown`). Los 6 legítimos y los 5 existentes
   pasan hoy y tienen que seguir pasando (son los que impiden «arreglarlo» rechazando todo).
2. Verde: `bash $S/verificar.sh candados-h01-h03 2 'XDEBUG_MODE=off ./vendor/bin/pest tests/Candados/SeedersSinCredencialesEnProduccionTest.php'` → exit 0.

**Criterios de aceptación:** los 23 casos del archivo en verde; `tests/Fixtures/Cumple` y `NoCumple` intactos;
`tests/Adopcion/TodosTest.php` sigue verde (Tarea final).

### Archivo literal de la Tarea 2

#### `tests/Candados/SeedersSinCredencialesEnProduccionTest.php`

````php
<?php

declare(strict_types=1);

use Muni\Candados\Candados\SeedersSinCredencialesEnProduccion;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\AssertionFailedError;

$fixtures = dirname(__DIR__).'/Fixtures';

$cumple = new SeedersSinCredencialesEnProduccion($fixtures.'/Cumple/database/seeders');
$noCumple = new SeedersSinCredencialesEnProduccion($fixtures.'/NoCumple/database/seeders');

it('pasa con seeders que miran el entorno antes de sembrar', function () use ($cumple): void {
    $cumple->ningunSeederSiembraCredencialesSinExcluirProduccion();
    $cumple->laGuardiaDeEntornoVaAntesDeLaPrimeraContrasena();
});

it('detecta el seeder que siembra credenciales sin mirar nunca el entorno', function () use ($noCumple): void {
    expect(fn () => $noCumple->ningunSeederSiembraCredencialesSinExcluirProduccion())
        ->toThrow(AssertionFailedError::class, 'siembran credenciales también en producción: SinGuardiaSeeder.php');
});

it('detecta la guardia que llega después de la primera contraseña', function () use ($noCumple): void {
    expect(fn () => $noCumple->laGuardiaDeEntornoVaAntesDeLaPrimeraContrasena())
        ->toThrow(AssertionFailedError::class, 'GuardiaTardiaSeeder.php: siembra una contraseña antes de mirar el entorno');
});

it('falla claro si el directorio de seeders no existe', function () use ($fixtures): void {
    $candado = new SeedersSinCredencialesEnProduccion($fixtures.'/NoExiste/database/seeders');

    expect(fn () => $candado->ningunSeederSiembraCredencialesSinExcluirProduccion())
        ->toThrow(AssertionFailedError::class, 'no existe el directorio de seeders');
});

/*
 * El mismo hueco estructural que PwaSinRestosDelScaffold (2026-09-10): un
 * sistema sin ningún seeder que llame Hash::make es legítimo (no todo
 * sistema siembra credenciales de demo), pero antes la aserción vivía DENTRO
 * del bucle, gateada por archivo: con cero seeders que la disparen, el
 * bucle corría cero veces y el test quedaba sin ninguna aserción real.
 */
it('un directorio de seeders sin ninguno que siembre credenciales deja constancia de que se revisó', function (): void {
    $ruta = sys_get_temp_dir().'/seeders-sin-credenciales-'.uniqid();
    mkdir($ruta);
    file_put_contents(
        $ruta.'/CategoriasSeeder.php',
        "<?php\nnamespace Database\Seeders;\nuse Illuminate\Database\Seeder;\nclass CategoriasSeeder extends Seeder { public function run(): void { /* sin credenciales */ } }\n"
    );

    $candado = new SeedersSinCredencialesEnProduccion($ruta);

    try {
        $antes = Assert::getCount();

        $candado->laGuardiaDeEntornoVaAntesDeLaPrimeraContrasena();

        expect(Assert::getCount())->toBeGreaterThan(
            $antes,
            'sin ningún seeder que siembre credenciales, la comprobación no dejó ninguna aserción: '.
            'vuelve a quedar muda ante el caso vacío'
        );
    } finally {
        unlink($ruta.'/CategoriasSeeder.php');
        rmdir($ruta);
    }
});

/*
 * H-02 (auditoría 2026-12-01): el candado solo reconocía `Hash::make(` como
 * siembra y daba por buena la guardia por la mera PRESENCIA de la cadena,
 * aunque estuviera invertida o en un comentario. El DatabaseSeeder por
 * omisión de Laravel 11+ (`User::factory()->create([...])`) pasaba en verde.
 */
$unSeeder = function (string $cuerpo): string {
    $ruta = sys_get_temp_dir().'/seeders-h02-'.uniqid('', true);
    mkdir($ruta);
    file_put_contents(
        $ruta.'/CuentasSeeder.php',
        "<?php\n\nnamespace Database\\Seeders;\n\nuse App\\Models\\User;\nuse Illuminate\\Database\\Seeder;\nuse Illuminate\\Support\\Facades\\DB;\nuse Illuminate\\Support\\Facades\\Hash;\n\n"
        ."class CuentasSeeder extends Seeder\n{\n".$cuerpo."\n}\n"
    );

    return $ruta;
};

it('detecta credenciales sembradas sin excluir producción', function (string $cuerpo) use ($unSeeder): void {
    $candado = new SeedersSinCredencialesEnProduccion($unSeeder($cuerpo));

    expect(fn () => $candado->ningunSeederSiembraCredencialesSinExcluirProduccion())
        ->toThrow(AssertionFailedError::class, 'CuentasSeeder.php');
})->with([
    'factory de User, como el DatabaseSeeder de Laravel' => [
        'public function run(): void { User::factory()->create(["email" => "admin@example.test"]); }',
    ],
    'factory del modelo de usuario configurado (Usuario)' => [
        'public function run(): void { \App\Models\Usuario::factory()->create(); }',
    ],
    'bcrypt' => [
        'public function run(): void { User::create(["email" => "a@example.test", "password" => bcrypt("secreto")]); }',
    ],
    'contraseña en claro con el cast hashed' => [
        "public function run(): void { User::create(['email' => 'a@example.test', 'password' => 'secreto']); }",
    ],
    'insert directo en la tabla users' => [
        'public function run(): void { DB::table("users")->insert(["email" => "a@example.test", "password" => "x"]); }',
    ],
    'guardia invertida: siembra DENTRO del if de producción' => [
        "public function run(): void { if (app()->environment('production')) { User::create(['password' => Hash::make('admin')]); } }",
    ],
    'guardia invertida con isProduction()' => [
        'public function run(): void { if (app()->isProduction()) { User::factory()->create(); } }',
    ],
    'la guardia solo está en un comentario' => [
        "public function run(): void {\n// if (app()->isProduction()) { return; }\nUser::create(['password' => Hash::make('x')]); }",
    ],
    'la guardia solo está en un docblock' => [
        "/** Antes hacía: if (app()->environment('production')) { return; } */\npublic function run(): void { User::factory()->create(); }",
    ],
    'una lista de entornos que no incluye production, negada' => [
        "public function run(): void { if (! app()->environment(['local'])) { return; } User::factory()->create(); }",
    ],
    'if negado que no envuelve la siembra' => [
        "public function run(): void { if (! app()->isProduction()) { \$this->command?->info('x'); } User::factory()->create(); }",
    ],
]);

it('detecta la siembra que queda fuera del if negado aunque otra quede dentro', function () use ($unSeeder): void {
    $candado = new SeedersSinCredencialesEnProduccion($unSeeder(
        "public function run(): void {\nif (! app()->environment('production')) {\nUser::factory()->create();\n}\nUser::create(['email' => 'b@example.test', 'password' => 'secreto']);\n}"
    ));

    expect(fn () => $candado->laGuardiaDeEntornoVaAntesDeLaPrimeraContrasena())
        ->toThrow(AssertionFailedError::class, 'CuentasSeeder.php: siembra una contraseña antes de mirar el entorno');
});

it('acepta las formas legítimas de excluir producción antes de sembrar', function (string $cuerpo) use ($unSeeder): void {
    $candado = new SeedersSinCredencialesEnProduccion($unSeeder($cuerpo));

    $candado->ningunSeederSiembraCredencialesSinExcluirProduccion();
    $candado->laGuardiaDeEntornoVaAntesDeLaPrimeraContrasena();
})->with([
    'return temprano con aviso' => [
        "public function run(): void {\nif (app()->environment('production')) {\n\$this->command?->warn('omitido en producción');\n\nreturn;\n}\nUser::factory()->create();\n}",
    ],
    'return temprano con isProduction() y lista' => [
        "public function run(): void {\nif (app()->isProduction() || ! app()->environment(['local', 'testing'])) {\nreturn;\n}\nUser::updateOrCreate(['email' => 'a@example.test'], ['password' => Hash::make('password')]);\n}",
    ],
    'throw temprano' => [
        "public function run(): void {\nif (app()->environment('production') || ! app()->environment(['local', 'testing'])) {\nthrow new \\RuntimeException('solo local');\n}\nUser::factory()->create();\n}",
    ],
    'if negado que envuelve un método privado definido después' => [
        "public function run(): void {\nif (! app()->environment('production')) {\n\$this->sembrarUsuariosDemo();\n}\n}\n\nprivate function sembrarUsuariosDemo(): void {\nUser::updateOrCreate(['email' => 'demo@example.test'], ['password' => Hash::make('password')]);\n}",
    ],
    'if negado con conjunción' => [
        "public function run(): void {\nif (! app()->isProduction() && app()->environment(['local', 'testing'])) {\nUser::factory()->create();\n}\n}",
    ],
    'if negado con lista que incluye production' => [
        "public function run(): void {\nif (! app()->environment('testing', 'production')) {\nUser::factory()->create();\n}\n}",
    ],
]);
````

## Tarea 3 — H-03: ver las llamadas por sus argumentos, sin comentarios, y recorrer las vistas Volt

**Archivos:**
- `src/Candados/NadieEmiteCookieDeRecordar.php` (código).
- Test: `tests/Candados/NadieEmiteCookieDeRecordarTest.php` (reemplazo completo, literal abajo; los cuatro tests
  existentes quedan idénticos salvo el comentario del tercero, se agregan cuatro).

**Contrato del candado (lo que hay que implementar):**
- Las `PATRONES` actuales se conservan con sus descripciones exactas (el test existente las busca), pero se
  aplican sobre el contenido **sin comentarios** (`token_get_all()`, quitando `T_COMMENT` y `T_DOC_COMMENT`).
- Detección nueva por tokens (`token_get_all()`, saltando `T_WHITESPACE`, `T_COMMENT`, `T_DOC_COMMENT`):
  - un `T_STRING` cuyo nombre, sin distinguir mayúsculas, es `login`, `loginUsingId`, `attempt` o `attemptWhen`;
  - precedido por `T_OBJECT_OPERATOR` o `T_NULLSAFE_OBJECT_OPERATOR` cuando la cadena del receptor —los tokens
    hacia atrás desde `->` mientras sean `T_STRING`, `T_VARIABLE`, `T_NAME_*`, `->`, `?->`, `::` o grupos
    `(…)` balanceados— contiene algún `T_STRING`/`T_VARIABLE`/`T_NAME_*` con `auth` o `guard` (sin distinguir
    mayúsculas): `auth()->login`, `Auth::guard('web')->login`, `Filament::auth()->login`, `$this->guard->attempt`
    cuentan; `$limitador->attempt` no; **o** por
    `T_DOUBLE_COLON` cuando el token anterior a `::` es `T_STRING`, `T_NAME_QUALIFIED` o
    `T_NAME_FULLY_QUALIFIED` cuyo último segmento (tras `\`) es `Auth` sin distinguir mayúsculas
    (`RateLimiter::attempt` no cuenta);
  - y seguido por `(` (una declaración `function login(` no cuenta: va precedida por `T_FUNCTION`).
  - Se separan los argumentos de primer nivel por comas, llevando la profundidad de `(`, `[`, `{` (incluidos
    `T_CURLY_OPEN` y `T_DOLLAR_OPEN_CURLY_BRACES`); una coma final sin argumento se ignora.
  - El argumento de recordar es el nombrado `remember:` si existe (su valor es el texto DESPUÉS de los dos
    puntos); si no, el posicional: índice 1 para `login`, `loginUsingId` y `attempt`; índice 2 para `attemptWhen`.
  - Si existe y su valor, recortado y en minúsculas, no es exactamente `false` → hallazgo con la descripción
    `"{$metodo}(…) con argumento de recordar distinto de false"` (`$metodo` tal como está escrito).
  - Un mismo archivo puede salir por una regex y por los tokens a la vez: no hace falta deduplicar.
- Directorios por omisión: `app/` y `routes/` (obligatorios, falla clara si faltan, como hoy) **más**
  `resources/views/` solo si existe. Con `$directorios` explícitos, todos siguen siendo obligatorios.
- El filtro `->name('*.php')` se mantiene (ya incluye `*.blade.php`).
- Actualizar el docblock de la clase.

**Verificación (literal):**
1. Rojo, tras copiar el test y antes de tocar `src/`:
   `bash $S/verificar.sh candados-h01-h03 3 --rojo 'XDEBUG_MODE=off ./vendor/bin/pest tests/Candados/NadieEmiteCookieDeRecordarTest.php'`
   Rojo medido por el arquitecto sobre `b975e15` (13 failed, 14 passed): los 11 casos de «detecta las formas
   posicionales…» (`AssertionFailedError not thrown`), «no marca … en un comentario» (la regex vieja ve
   `Auth::attempt($c,` dentro del comentario: «Vuelve a emitirse la cookie de recordar en:») y «recorre las vistas
   Volt» (no lanza). El resto pasa hoy y tiene que seguir pasando.
2. Verde: `bash $S/verificar.sh candados-h01-h03 3 'XDEBUG_MODE=off ./vendor/bin/pest tests/Candados/NadieEmiteCookieDeRecordarTest.php'` → exit 0.

**Criterios de aceptación:** todos los casos del archivo en verde; `tests/NoCumple/CookieDeRecordarInerteTest.php`
y `tests/Adopcion/TodosTest.php` siguen verdes (Tarea final).

### Archivo literal de la Tarea 3

#### `tests/Candados/NadieEmiteCookieDeRecordarTest.php`

````php
<?php

declare(strict_types=1);

use Muni\Candados\Candados\NadieEmiteCookieDeRecordar;
use PHPUnit\Framework\AssertionFailedError;

$fixtures = dirname(__DIR__).'/Fixtures';

$cumple = new NadieEmiteCookieDeRecordar([$fixtures.'/Cumple/app', $fixtures.'/Cumple/routes']);
$noCumple = new NadieEmiteCookieDeRecordar([$fixtures.'/NoCumple/app', $fixtures.'/NoCumple/routes']);

it('pasa con código que no pide la cookie por ningún lado', function () use ($cumple): void {
    $cumple->ningunCodigoDelSistemaVuelveAPedirLaCookieDeRecordar();
});

it('detecta cada forma de volver a pedir la cookie, nombrando el archivo', function () use ($noCumple): void {
    try {
        $noCumple->ningunCodigoDelSistemaVuelveAPedirLaCookieDeRecordar();
    } catch (AssertionFailedError $falla) {
        $mensaje = $falla->getMessage();

        expect(str_contains($mensaje, 'Vuelve a emitirse la cookie de recordar en:'))->toBeTrue($mensaje);
        expect(str_contains($mensaje, "AccesoController.php → \$request->boolean('remember')"))->toBeTrue($mensaje);
        expect(str_contains($mensaje, 'AccesoController.php → Auth::attempt($credenciales, …) con segundo argumento'))->toBeTrue($mensaje);
        expect(str_contains($mensaje, 'web.php → Auth::login(…, remember: true)'))->toBeTrue($mensaje);

        return;
    }

    $this->fail('el candado no detectó ninguna de las tres formas de pedir la cookie');
});

it('nombra el archivo relativo a la raíz del proyecto cuando está dentro', function (): void {
    // Sobre la raíz de la aplicación de mentira (tests/Fixtures/Cumple), con los
    // valores por omisión: app/, routes/ y resources/views/ de esa raíz.
    $candado = new NadieEmiteCookieDeRecordar;

    $candado->ningunCodigoDelSistemaVuelveAPedirLaCookieDeRecordar();

    $conHallazgos = new NadieEmiteCookieDeRecordar([base_path('../NoCumple/app')]);

    expect(fn () => $conHallazgos->ningunCodigoDelSistemaVuelveAPedirLaCookieDeRecordar())
        ->toThrow(AssertionFailedError::class, 'NoCumple/app/Http/Controllers/AccesoController.php → ');
});

it('falla claro si un directorio a revisar no existe', function () use ($fixtures): void {
    $candado = new NadieEmiteCookieDeRecordar([$fixtures.'/Cumple/app', $fixtures.'/Cumple/no-existe']);

    expect(fn () => $candado->ningunCodigoDelSistemaVuelveAPedirLaCookieDeRecordar())
        ->toThrow(AssertionFailedError::class, 'no existe el directorio');
});

/*
 * H-03 (auditoría 2026-12-01): las formas más comunes de pedir la cookie no
 * calzaban con ningún patrón —posicional sin `remember:`, primer argumento
 * array literal o llamada a método, el LoginForm de Breeze— y Volt en
 * resources/views no se recorría.
 */
$unArchivo = function (string $codigo): string {
    $directorio = sys_get_temp_dir().'/cookie-h03-'.uniqid('', true);
    mkdir($directorio);
    file_put_contents($directorio.'/Login.php', "<?php\n\nuse Illuminate\\Support\\Facades\\Auth;\n\n".$codigo."\n");

    return $directorio;
};

it('detecta las formas posicionales y con array de pedir la cookie', function (string $codigo) use ($unArchivo): void {
    expect(fn () => (new NadieEmiteCookieDeRecordar([$unArchivo($codigo)]))->ningunCodigoDelSistemaVuelveAPedirLaCookieDeRecordar())
        ->toThrow(AssertionFailedError::class, 'Login.php');
})->with([
    'Auth::login posicional' => ['Auth::login($user, true);'],
    'auth()->login posicional' => ['auth()->login($usuario, true);'],
    'Auth::loginUsingId posicional' => ['Auth::loginUsingId($id, true);'],
    'Auth::attempt con array literal' => ['Auth::attempt(["email" => $e, "password" => $p], $request->filled("remember"));'],
    'Auth::attempt con llamada a método (LoginForm de Breeze)' => ['Auth::attempt($this->only(["email", "password"]), $this->remember);'],
    'remember: con variable' => ['Auth::login($user, remember: $request->remember);'],
    'Auth con nombre completo y TRUE en mayúsculas' => ['\Illuminate\Support\Facades\Auth::login($user, TRUE);'],
    'Auth::guard()->login posicional' => ['Auth::guard("web")->login($user, true);'],
    'attemptWhen con tercer argumento' => ['Auth::attemptWhen($credenciales, [fn ($u) => true], true);'],
    'Filament::auth()->login posicional' => ['Filament::auth()->login($usuario, true);'],
    'en varias líneas' => ["Auth::attempt(\n    \$this->only(['email', 'password']),\n    \$this->boolean('recordar'),\n);"],
]);

it('no marca las formas que no piden la cookie', function (string $codigo) use ($unArchivo): void {
    (new NadieEmiteCookieDeRecordar([$unArchivo($codigo)]))->ningunCodigoDelSistemaVuelveAPedirLaCookieDeRecordar();
})->with([
    'attempt sin segundo argumento' => ['Auth::attempt($credenciales);'],
    'login sin segundo argumento' => ['Auth::login($user);'],
    'login con false literal' => ['Auth::login($user, false);'],
    'attempt con array y false' => ['Auth::attempt(["email" => $e, "password" => $p], false);'],
    'remember: false' => ['Auth::login($user, remember: false);'],
    'RateLimiter::attempt no es Auth' => ['RateLimiter::attempt("enviar:".$id, 5, fn () => true);'],
    'attempt de un limitador por instancia no es Auth' => ['$limitador->attempt("enviar:".$id, 5, $callback);'],
    'en un comentario' => ["// Auth::login(\$user, true);\n/* Auth::attempt(\$c, true); */"],
    'en una cadena' => ["\$texto = 'Auth::login(\$user, true)';"],
    'declarar un método login no es llamarlo' => ['class Formulario { public function login(string $a, bool $b): void {} }'],
]);

it('recorre las vistas Volt de resources/views por omisión', function (): void {
    $raiz = sys_get_temp_dir().'/proyecto-volt-'.uniqid('', true);
    mkdir($raiz.'/app', 0777, true);
    mkdir($raiz.'/routes', 0777, true);
    mkdir($raiz.'/resources/views/livewire/pages/auth', 0777, true);
    file_put_contents($raiz.'/routes/web.php', "<?php\n");
    file_put_contents(
        $raiz.'/resources/views/livewire/pages/auth/login.blade.php',
        "<?php\n\nuse Illuminate\\Support\\Facades\\Auth;\nuse Livewire\\Volt\\Component;\n\nnew class extends Component\n{\n    public bool \$remember = false;\n\n"
        ."    public function login(): void\n    {\n        Auth::attempt(\$this->only(['email', 'password']), \$this->remember);\n    }\n}; ?>\n\n<form wire:submit=\"login\"></form>\n"
    );

    app()->setBasePath($raiz);

    expect(fn () => (new NadieEmiteCookieDeRecordar)->ningunCodigoDelSistemaVuelveAPedirLaCookieDeRecordar())
        ->toThrow(AssertionFailedError::class, 'resources/views/livewire/pages/auth/login.blade.php');
});

it('no falla si el proyecto no tiene resources/views', function (): void {
    $raiz = sys_get_temp_dir().'/proyecto-sin-vistas-'.uniqid('', true);
    mkdir($raiz.'/app', 0777, true);
    mkdir($raiz.'/routes', 0777, true);
    file_put_contents($raiz.'/routes/web.php', "<?php\n");

    app()->setBasePath($raiz);

    (new NadieEmiteCookieDeRecordar)->ningunCodigoDelSistemaVuelveAPedirLaCookieDeRecordar();
});
````

## Respuesta a la crítica

Crítica de la ronda 1: DeepSeek está vetado en repos municipales (rc=6) y el arnés instalado no conecta
Antigravity a `sellar`. La crítica la hizo una instancia independiente de Opus, de solo lectura, sin el
razonamiento del arquitecto. Veredicto: `CRITICA: OBJECIONES`. Qué se hizo con cada punto:

1. **(Bloqueante, aceptada.)** H-01: Filament 5.12.4 no consulta `canDelete*`/`canRestore*`/`canForceDelete*`.
   Lo confirmé en `HasAuthorization.php:143-181` y en `Page.php:454-464`. El contrato ahora exige
   `get<Habilidad>AuthorizationResponse()` para esas habilidades. La fixture legítima pasó a
   `ResourceSinPolicyConAutorizacionPropia`, que sobreescribe `getDelete*AuthorizationResponse()`. Se agregaron
   `ResourceConSoloCanDelete` (rojo, nombra solo `delete`) y un test de comportamiento que muestra que
   `canDelete()` no protege.
2. **(Bloqueante, aceptada.)** H-02: una guardia negada solo cubre su bloque y los métodos `$this->m()` que se
   llaman desde él. Un `if (! …)` que no envuelve ninguna siembra ya no cuenta. La comprobación de forma revisa
   cada siembra. Se agregaron dos casos: uno en el dataset de fallos y un test de siembra fuera del bloque.
3. **(Aceptada.)** `checkPolicyExistence(false)` cuenta como cubierto: falla cerrado vía `Gate::inspect`. Hay un
   test que lo comprueba con su comportamiento.
4. **(Aceptada.)** H-03: con `->`, el receptor tiene que mencionar `auth` o `guard`. Se agregaron un caso «no marca»
   (`$limitador->attempt("…", 5, $callback)`) y uno «marca» (`Filament::auth()->login`).
5. **(Aceptada.)** Queda explícito que con `remember:` se compara el valor que va después de los dos puntos.
6. **(Aceptada como límite.)** La salida temprana dentro de un helper definido antes de la siembra se anotó en
   «Fuera de alcance».
7. **(Diferida.)** Los directorios temporales de los datasets quedan sin borrar. Es deuda anotada.
8. **(Aceptada.)** Los conteos de rojos y de tests se unificaron con lo medido.

Todos los rojos se volvieron a medir sobre `b975e15` con los archivos literales de este plan, en una copia
desechable del worktree.

## Tarea final — verificación de cierre

1. `CHANGELOG.md`: bajo `[Sin publicar]` (crearla si no existe, arriba de la última versión), una sección
   `### Seguridad` con tres viñetas: H-01, H-02 y H-03 (qué falso verde cerraba cada candado). No mover a una
   versión ni cambiar tags.
2. Comandos (literales, en este orden; todos exit 0):
   - `bash $S/verificar.sh candados-h01-h03 final './vendor/bin/pint --test'`
   - `bash $S/verificar.sh candados-h01-h03 final '/home/cesar/bin/carga-segura candados-h01h03-stan -- env XDEBUG_MODE=off ./vendor/bin/phpstan analyse --memory-limit=1G --no-progress'`
   - `bash $S/verificar.sh candados-h01-h03 final '/home/cesar/bin/carga-segura candados-h01h03-suite -- env XDEBUG_MODE=off ./vendor/bin/pest'`
   - `bash $S/verificar.sh candados-h01-h03 final 'red-team-fuzzer --base b975e15 .'`
   - `bash $S/verificar.sh candados-h01-h03 final 'universal-pattern-detector --with-semgrep --base b975e15 .'`
3. Sin cambios sin commitear al terminar (`git status --porcelain` vacío salvo `.superpowers/`).

**Criterios de aceptación:** PHPStan nivel 8 sin errores y sin baseline; la suite completa en verde, sin tests
omitidos nuevos; los dos escáneres con salida 0 (un hallazgo alto se corrige, no se silencia).

## Fuera de alcance

- H-04 a H-12 de la auditoría (incluido H-05 `ErroresNoSalenDelPais`) y cualquier candado nuevo.
- Recorrer RelationManagers, `skipAuthorization()` de un Resource, las habilidades `reorder`/`replicate`, y el
  caso «sin paneles en testing da verde sin revisar nada» (citado como «por confirmar» en H-01): no se tocan.
- Meter `ningunResourceSinAutorizacion` en `Candados::todos()` (H-10).
- Comprobar la guardia de seeders por comportamiento (correr `db:seed` con `APP_ENV=production`): se queda en
  análisis estático. Límites conocidos que se aceptan: un `if (! …isProduction() || $otra)` negado con
  disyunción pasa como guardia válida; una salida temprana dentro de un helper o closure definido ANTES de la
  siembra la cubre aunque no corra en `run()`.
- Borrar los directorios temporales que crean los datasets nuevos (sugerencia menor de la crítica, aceptada como
  deuda).
- Dependencias nuevas en `composer.json`, cambios en `phpstan.neon`, baseline o `@phpstan-ignore`.
- Cualquier archivo de `tests/Fixtures/Cumple/` o `tests/Fixtures/NoCumple/`.
- No tocar `~/.claude`, el arnés de la skill (`claude-arquitecto.sh`, `proveedores.sh`, `verificar.sh`,
  `comprobar-*.sh`, `minimax-construye.sh`), los hooks de `.githooks/` ni `.githooks/strix-guard.sha256`.
- No exportar ni subir `CARGA_MAX_*` ni otra variable de `carga-segura`.
- Nada de push, PR, merge, tag ni bump de versión: lo hace César.

PLAN_LISTO
