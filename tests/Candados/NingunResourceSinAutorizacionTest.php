<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Illuminate\Support\Facades\Gate;
use Muni\Candados\Candados\NingunResourceSinAutorizacion;
use Muni\Candados\Tests\Fixtures\App\Filament\Resources\ResourceConPapelera;
use Muni\Candados\Tests\Fixtures\App\Filament\Resources\ResourceConPolicyDeSoloLectura;
use Muni\Candados\Tests\Fixtures\App\Filament\Resources\ResourceConPolicyRegistrada;
use Muni\Candados\Tests\Fixtures\App\Filament\Resources\ResourceConSoloCanDelete;
use Muni\Candados\Tests\Fixtures\App\Filament\Resources\ResourceSinComprobarPolicy;
use Muni\Candados\Tests\Fixtures\App\Filament\Resources\ResourceSinPolicyConAutorizacionPropia;
use Muni\Candados\Tests\Fixtures\App\Filament\Resources\ResourceSinPolicyConCanViewAnyPropio;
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
