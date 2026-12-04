<?php

declare(strict_types=1);

namespace Muni\Candados\Candados;

use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Gate;
use Muni\Candados\Candado;
use PHPUnit\Framework\Assert;
use ReflectionMethod;

/**
 * Candado: ningún Resource de Filament queda sin autorización real.
 *
 * El autodescubrimiento de Laravel (`Gate::guessPolicyName()`) solo construye
 * candidatos `App\Policies\*` a partir de modelos que viven en `App\Models`.
 * Si el modelo del Resource viene de un paquete —`Spatie\Activitylog\Models\Activity`,
 * o `Muni\Shared\Onboarding\OnboardingTour` tras adoptar el paquete
 * compartido— nunca la encuentra, y hace falta un `Gate::policy()` explícito.
 *
 * Y lo contraintuitivo: cuando NO hay policy para el modelo, o la policy no
 * TIENE el método de una habilidad, y el modo estricto está apagado (ninguno
 * de los nueve sistemas lo configura), Filament devuelve `Response::allow()`
 * (ver `vendor/filament/filament/src/helpers.php`, función
 * `get_authorization_response()`, que solo consulta la policy si
 * `method_exists($policy, $habilidad)`). La ausencia CONCEDE, no deniega: una
 * policy con solo `viewAny()` deja editar y borrar a quien puede listar.
 *
 * Por eso el candado no confía en que exista un archivo con el nombre
 * correcto ni en que exista una policy: barre `Filament::getPanels()` y, para
 * cada Resource, exige cada habilidad que usan sus páginas y acciones por
 * omisión (`viewAny`, `view`, `create`, `update`, `delete`, `deleteAny`, y si
 * el modelo usa SoftDeletes también `restore`, `restoreAny`, `forceDelete` y
 * `forceDeleteAny`). Una habilidad está cubierta si la policy que resuelve
 * `Gate::getPolicyFor()` —lo mismo que Filament consulta en el request real—
 * tiene su método, o si el propio Resource sobreescribe el método por donde
 * Filament 5 de verdad pregunta (comprobado con
 * `ReflectionMethod::getDeclaringClass()`): `canViewAny/canView/canCreate/
 * canEdit` o el `get<Habilidad>AuthorizationResponse()` correspondiente. Para
 * borrar, restaurar y borrar para siempre `can<Habilidad>()` NO cubre: las
 * acciones llaman a `get<Habilidad>AuthorizationResponse()` directo.
 *
 * Fallan cerrado y se dan por cubiertos: los Resources de un panel con
 * `->strictAuthorization()` (Filament lanza ante el método que falta) y los
 * Resources con `checkPolicyExistence(false)` (pregunta a `Gate::inspect()`,
 * que deniega lo no definido).
 *
 * No está en `Candados::todos()` (ver el docblock del método en Candados.php):
 * no hay medición de cuántos de los nueve sistemas lo cumplen hoy, y meterlo
 * a ciegas podría poner varias suites en rojo de golpe.
 */
final class NingunResourceSinAutorizacion extends Candado
{
    /**
     * Habilidad => métodos del Resource que, sobreescritos, la cubren a mano.
     *
     * @var array<string, list<string>>
     */
    private const HABILIDADES = [
        'viewAny' => ['canViewAny', 'getViewAnyAuthorizationResponse'],
        'view' => ['canView', 'getViewAuthorizationResponse'],
        'create' => ['canCreate', 'getCreateAuthorizationResponse'],
        'update' => ['canEdit', 'getEditAuthorizationResponse'],
        'delete' => ['getDeleteAuthorizationResponse'],
        'deleteAny' => ['getDeleteAnyAuthorizationResponse'],
    ];

    /**
     * Las de la papelera, solo si el modelo usa SoftDeletes.
     *
     * @var array<string, list<string>>
     */
    private const HABILIDADES_DE_PAPELERA = [
        'restore' => ['getRestoreAuthorizationResponse'],
        'restoreAny' => ['getRestoreAnyAuthorizationResponse'],
        'forceDelete' => ['getForceDeleteAuthorizationResponse'],
        'forceDeleteAny' => ['getForceDeleteAnyAuthorizationResponse'],
    ];

    /**
     * @param  array<class-string, class-string>  $politicasExactas  modelo => policy que TIENE que resolver, además del barrido general
     */
    public function __construct(
        private readonly array $politicasExactas = [],
    ) {}

    public function registrar(): void
    {
        $candado = $this;

        it('todo Resource de Filament autoriza cada habilidad, con su policy o sobreescribiendo dónde Filament pregunta', function () use ($candado): void {
            $candado->todoResourceAutorizaDeVerdad();
        });

        if ($this->politicasExactas !== []) {
            it('las policies exactas declaradas quedan registradas para su modelo', function () use ($candado): void {
                $candado->lasPoliticasExactasEstanRegistradas();
            });
        }
    }

    /**
     * El barrido: recorre todos los paneles y todos sus Resources, sin lista
     * que nadie tenga que mantener.
     */
    public function todoResourceAutorizaDeVerdad(): void
    {
        $fallos = [];

        foreach (Filament::getPanels() as $panel) {
            if ($panel->isAuthorizationStrict()) {
                continue;
            }

            foreach ($panel->getResources() as $resourceClase) {
                if (! class_exists($resourceClase)) {
                    continue;
                }

                if (! $resourceClase::shouldCheckPolicyExistence()) {
                    continue;
                }

                $modelo = $resourceClase::getModel();
                $policy = Gate::getPolicyFor($modelo);
                $faltan = $this->habilidadesSinCubrir($resourceClase, $modelo, $policy);

                if ($faltan === []) {
                    continue;
                }

                $nombrePolicy = is_object($policy) ? $policy::class : 'ninguna policy';

                $fallos[] = "{$resourceClase} (modelo {$modelo}, {$nombrePolicy}) no autoriza: ".implode(', ', $faltan)
                    .'. Sin el método, Filament concede (Response::allow() por omisión). Agregá esos métodos a la '
                    ."policy de {$modelo} (con Gate::policy() si el modelo no vive en App\\Models), sobreescribí "
                    ."get<Habilidad>AuthorizationResponse() en {$resourceClase} (o canViewAny/canView/canCreate/"
                    .'canEdit para esas cuatro) o activá ->strictAuthorization() en el panel.';
            }
        }

        Assert::assertSame(
            [],
            $fallos,
            "hay Resources de Filament sin autorización real:\n".implode("\n", $fallos)
        );
    }

    /**
     * La lista explícita opcional: afirma la clase EXACTA, no solo que exista
     * alguna. Sirve para fijar el arreglo de un modelo puntual (el de
     * `OnboardingTourPolicy`, por ejemplo) más allá del barrido general.
     */
    public function lasPoliticasExactasEstanRegistradas(): void
    {
        foreach ($this->politicasExactas as $modelo => $policyEsperada) {
            $policyReal = Gate::getPolicyFor($modelo);
            $policyReal = is_object($policyReal) ? $policyReal::class : $policyReal;

            Assert::assertSame(
                $policyEsperada,
                $policyReal,
                "«{$modelo}» tiene que resolver a {$policyEsperada} y resolvió a "
                .($policyReal ?? 'ninguna policy').': revisá el Gate::policy() que lo registra'
            );
        }
    }

    /**
     * Las habilidades que ni la policy ni el Resource cubren, en orden.
     *
     * @return list<string>
     */
    private function habilidadesSinCubrir(string $resourceClase, string $modelo, mixed $policy): array
    {
        $habilidades = self::HABILIDADES;

        if (in_array(SoftDeletes::class, class_uses_recursive($modelo), true)) {
            $habilidades += self::HABILIDADES_DE_PAPELERA;
        }

        if ($this->declaraSuPropio($resourceClase, 'getAuthorizationResponse')) {
            return [];
        }

        $faltan = [];

        foreach ($habilidades as $habilidad => $metodos) {
            if (is_object($policy) && method_exists($policy, $habilidad)) {
                continue;
            }

            foreach ($metodos as $metodo) {
                if ($this->declaraSuPropio($resourceClase, $metodo)) {
                    continue 2;
                }
            }

            $faltan[] = $habilidad;
        }

        return $faltan;
    }

    /**
     * Comprobable con la clase que declara el método, no con su resultado: un
     * Resource que sobreescribe `canEdit()` para devolver `false` a propósito
     * sigue autorizando a mano, y no tiene por qué tener policy.
     */
    private function declaraSuPropio(string $resourceClase, string $metodo): bool
    {
        if (! method_exists($resourceClase, $metodo)) {
            return false;
        }

        $reflexion = new ReflectionMethod($resourceClase, $metodo);

        return $reflexion->getDeclaringClass()->getName() !== Resource::class;
    }
}
