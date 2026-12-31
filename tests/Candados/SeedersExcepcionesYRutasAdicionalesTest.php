<?php

declare(strict_types=1);

use Muni\Candados\Candados;
use Muni\Candados\Candados\SeedersSinCredencialesEnProduccion;
use PHPUnit\Framework\AssertionFailedError;

/*
 * L2b del motor de demo: excepciones declaradas y rutas adicionales. La guarda
 * declarada responde `true` solo cuando SE PUEDE sembrar (falsa en producción):
 * tiene la polaridad contraria a `isProduction()`, y confundirlas sería sembrar
 * justo en producción.
 */
const GUARDA = 'EntornoDeDemo::permiteCredencialesConocidas()';
const MOTIVO = 'El paquete de demo siembra cuentas efímeras fuera de producción.';
const PAQUETE = 'vendor/muni-graneros/laravel-muni-demo/database/seeders';
const ARCHIVO = PAQUETE.'/DemoSeeder.php';

$proyecto = function (?string $cuerpo = null, ?string $local = null): string {
    $raiz = sys_get_temp_dir().'/seeders-excepcion-'.uniqid('', true);
    mkdir($raiz.'/database/seeders', 0700, true);
    mkdir($raiz.'/'.PAQUETE, 0700, true);

    $seeder = fn (string $clase, string $dentro): string => "<?php\n\nnamespace Database\\Seeders;\n\nuse Illuminate\\Database\\Seeder;\nuse Muni\\Demo\\EntornoDeDemo;\n\nclass {$clase} extends Seeder\n{\n{$dentro}\n}\n";

    file_put_contents($raiz.'/database/seeders/LocalSeeder.php', $seeder('LocalSeeder', $local ?? 'public function run(): void {}'));

    if ($cuerpo !== null) {
        file_put_contents($raiz.'/'.ARCHIVO, $seeder('DemoSeeder', $cuerpo));
    }

    app()->setBasePath($raiz);

    return $raiz;
};

$excepcion = fn (array $cambios = []): array => [array_merge(
    ['archivo' => ARCHIVO, 'guarda' => GUARDA, 'motivo' => MOTIVO],
    $cambios,
)];

$candado = fn (array $excepciones = []): SeedersSinCredencialesEnProduccion => new SeedersSinCredencialesEnProduccion(
    rutasAdicionales: [PAQUETE],
    excepciones: $excepciones,
);

$ambas = function (SeedersSinCredencialesEnProduccion $candado): void {
    $candado->ningunSeederSiembraCredencialesSinExcluirProduccion();
    $candado->laGuardiaDeEntornoVaAntesDeLaPrimeraContrasena();
};

$falla = function (SeedersSinCredencialesEnProduccion $candado, string $mensaje): void {
    expect(fn () => $candado->ningunSeederSiembraCredencialesSinExcluirProduccion())
        ->toThrow(AssertionFailedError::class, $mensaje);
    expect(fn () => $candado->laGuardiaDeEntornoVaAntesDeLaPrimeraContrasena())
        ->toThrow(AssertionFailedError::class);
};

$siembra = "User::create(['password' => Hash::make('password')]);";
$salida = "if (! EntornoDeDemo::permiteCredencialesConocidas()) { return; }\n";
$run = fn (string $dentro): string => "public function run(): void {\n{$dentro}\n}";

it('escanea las rutas adicionales: un seeder de vendor sin guarda falla', function () use ($proyecto, $run, $siembra, $candado, $falla): void {
    $proyecto($run($siembra));

    // Sin la ruta adicional el agujero sigue abierto: es lo que hay que cerrar.
    (new SeedersSinCredencialesEnProduccion)->ningunSeederSiembraCredencialesSinExcluirProduccion();

    $falla($candado(), ARCHIVO);
});

it('falla si una ruta adicional no existe', function () use ($proyecto): void {
    $proyecto();
    $candado = new SeedersSinCredencialesEnProduccion(rutasAdicionales: ['vendor/no/existe']);

    expect(fn () => $candado->ningunSeederSiembraCredencialesSinExcluirProduccion())
        ->toThrow(AssertionFailedError::class, 'no existe el directorio de seeders');
});

it('falla con una excepción obsoleta', function () use ($proyecto, $excepcion, $candado, $falla): void {
    $proyecto();

    $falla($candado($excepcion()), 'excepción obsoleta: '.ARCHIVO);
});

it('falla con una excepción sobre un archivo que no se escanea', function () use ($proyecto, $excepcion, $falla, $run, $salida, $siembra): void {
    $proyecto($run($salida.$siembra));

    $falla(new SeedersSinCredencialesEnProduccion(excepciones: $excepcion()), 'excepción obsoleta: '.ARCHIVO);
});

it('falla con una excepción mal declarada', function (array $cambios, string $mensaje) use ($proyecto, $excepcion, $candado, $run, $salida, $siembra): void {
    $proyecto($run($salida.$siembra));
    $declarado = $candado($excepcion($cambios));

    expect(fn () => $declarado->ningunSeederSiembraCredencialesSinExcluirProduccion())
        ->toThrow(AssertionFailedError::class, $mensaje);
    expect(fn () => $declarado->laGuardiaDeEntornoVaAntesDeLaPrimeraContrasena())
        ->toThrow(AssertionFailedError::class, $mensaje);
})->with([
    'sin motivo' => [['motivo' => null], 'excepción sin motivo suficiente'],
    'motivo vacío' => [['motivo' => ''], 'excepción sin motivo suficiente'],
    'motivo de 19 caracteres' => [['motivo' => str_repeat('á', 19)], 'excepción sin motivo suficiente'],
    'motivo de puros espacios' => [['motivo' => str_repeat(' ', 40)], 'excepción sin motivo suficiente'],
    'sin archivo' => [['archivo' => null], 'excepción sin archivo'],
    'sin guarda' => [['guarda' => null], 'excepción con guarda inválida'],
]);

/*
 * El seeder usa la MISMA guarda que se declara: sin la validación del nombre, el
 * candado daría verde.
 */
it('rechaza una guarda que no puede ser una guarda', function (string $guarda) use ($proyecto, $excepcion, $candado, $run, $siembra): void {
    $proyecto($run("if (! {$guarda}) { return; }\n".$siembra));
    $declarado = $candado($excepcion(['guarda' => $guarda]));

    expect(fn () => $declarado->ningunSeederSiembraCredencialesSinExcluirProduccion())
        ->toThrow(AssertionFailedError::class, 'excepción con guarda inválida');
    expect(fn () => $declarado->laGuardiaDeEntornoVaAntesDeLaPrimeraContrasena())
        ->toThrow(AssertionFailedError::class, 'excepción con guarda inválida');
})->with([
    'no es una llamada estática' => ['true'],
    'polaridad contraria' => ['App::isProduction()'],
    'isproduction en minúsculas' => ['App::isproduction()'],
    'environment' => ['App::environment()'],
    'self' => ['self::permite()'],
    'static' => ['static::permite()'],
    'parent' => ['Parent::permite()'],
]);

it('falla con la misma excepción declarada dos veces', function () use ($proyecto, $excepcion, $candado, $falla, $run, $salida, $siembra): void {
    $proyecto($run($salida.$siembra));

    $falla($candado([...$excepcion(), ...$excepcion()]), 'repetida');
});

it('falla un archivo exceptuado que no usa la guarda declarada', function (string $cuerpo) use ($proyecto, $excepcion, $candado, $falla): void {
    $proyecto($cuerpo);

    $falla($candado($excepcion()), 'DemoSeeder.php');
})->with([
    'sin guarda alguna' => [$run($siembra)],
    'otra clase con nombre parecido' => [$run("if (! OtroEntornoDeDemo::permiteCredencialesConocidas()) { return; }\n".$siembra)],
    'solo isProduction()' => [$run("if (app()->isProduction()) { return; }\n".$siembra)],
    'la guarda en un comentario' => [$run('// '.$salida.$siembra)],
    'la guarda dentro de un heredoc' => [$run("\$x = <<<TXT\n".$salida."TXT;\n".$siembra)],
    'la guarda dentro de un texto' => [$run("\$x = 'if (! EntornoDeDemo::permiteCredencialesConocidas()) { return; }';\n".$siembra)],
]);

it('dice que el exceptuado no llama a la guarda declarada', function () use ($proyecto, $excepcion, $candado, $run, $siembra): void {
    $proyecto($run("if (app()->isProduction()) { return; }\n".$siembra));

    expect(fn () => $candado($excepcion())->laGuardiaDeEntornoVaAntesDeLaPrimeraContrasena())
        ->toThrow(AssertionFailedError::class, 'DemoSeeder.php: no llama a la guarda declarada');
});

it('falla si la guarda llega después de la primera contraseña', function () use ($proyecto, $excepcion, $candado, $run, $salida, $siembra): void {
    $proyecto($run($siembra."\n".$salida));

    expect(fn () => $candado($excepcion())->laGuardiaDeEntornoVaAntesDeLaPrimeraContrasena())
        ->toThrow(AssertionFailedError::class, 'siembra una contraseña antes de mirar el entorno');
});

it('pasa un archivo exceptuado con la guarda antes de sembrar', function (string $cuerpo) use ($proyecto, $excepcion, $candado, $ambas): void {
    $proyecto($cuerpo);

    $ambas($candado($excepcion()));
})->with([
    'salida temprana' => [$run($salida.$siembra)],
    'salida temprana con aviso y throw' => [$run("\$this->command?->info('x');\nif (! \\Muni\\Demo\\EntornoDeDemo::permiteCredencialesConocidas()) {\n\$this->command?->warn('omitido; { sin demo }');\nthrow new \\RuntimeException('no');\n}\n".$siembra)],
    'salida temprana con otra condición en OR' => [$run("if (! EntornoDeDemo::permiteCredencialesConocidas() || User::query()->exists()) { return; }\n".$siembra)],
    'salida temprana con una llave suelta en un texto' => [$run("if (! EntornoDeDemo::permiteCredencialesConocidas()) {\n\$this->command?->warn('omitido {');\nreturn;\n}\n".$siembra)],
    'bloque positivo' => [$run("if (EntornoDeDemo::permiteCredencialesConocidas()) {\n".$siembra."\n}")],
    'isProduction() cuenta además de la guarda declarada' => [$run($salida.$siembra)."\nprivate function otra(): void {\nif (app()->isProduction()) { return; }\n".$siembra."\n}"],
    'bloque positivo con AND' => [$run("if (EntornoDeDemo::permiteCredencialesConocidas() && true) {\n".$siembra."\n}")],
]);

it('falla con las formas de la guarda que no protegen producción', function (string $cuerpo) use ($proyecto, $excepcion, $candado, $falla): void {
    $proyecto($cuerpo);

    $falla($candado($excepcion()), 'DemoSeeder.php');
})->with([
    'polaridad de isProduction: sale cuando sí se puede' => [$run("if (EntornoDeDemo::permiteCredencialesConocidas()) { return; }\n".$siembra)],
    'siembra dentro del if negado' => [$run("if (! EntornoDeDemo::permiteCredencialesConocidas()) {\n".$siembra."\nreturn;\n}")],
    'negado con AND' => [$run("if (! EntornoDeDemo::permiteCredencialesConocidas() && false) { return; }\n".$siembra)],
    'positivo con OR' => [$run("if (EntornoDeDemo::permiteCredencialesConocidas() || true) {\n".$siembra."\n}")],
    'comparada con false' => [$run("if (EntornoDeDemo::permiteCredencialesConocidas() === false) {\n".$siembra."\n}")],
    'callable de primera clase' => [$run("if (! EntornoDeDemo::permiteCredencialesConocidas(...)) { return; }\n".$siembra)],
    'doble negación' => [$run("if (!! EntornoDeDemo::permiteCredencialesConocidas()) { return; }\n".$siembra)],
    'salida que no sale' => [$run("if (! EntornoDeDemo::permiteCredencialesConocidas()) { logger('x'); }\n".$siembra)],
    'return condicional dentro de la salida' => [$run("if (! EntornoDeDemo::permiteCredencialesConocidas()) { if (false) { return; } }\n".$siembra)],
    'salida anidada en otro if' => [$run("if (false) {\n".$salida."}\n".$siembra)],
    'salida tras un if sin llaves' => [$run('if (false) '.$salida.$siembra)],
    'salida en un closure' => [$run("\$f = function () {\n".$salida."};\n".$siembra)],
    'return condicional sin llaves' => [$run("if (! EntornoDeDemo::permiteCredencialesConocidas()) { if (false) return; }\n".$siembra)],
    'return en un foreach sin llaves' => [$run("if (! EntornoDeDemo::permiteCredencialesConocidas()) { foreach ([] as \$x) return; }\n".$siembra)],
    'throw condicional como expresión' => [$run("if (! EntornoDeDemo::permiteCredencialesConocidas()) { false && throw new \\RuntimeException('x'); }\n".$siembra)],
    'salida anidada con sintaxis alternativa' => [$run("if (false):\nlogger('x');\n".$salida."endif;\n".$siembra)],
    'bloque positivo en sintaxis alternativa' => [$run("if (EntornoDeDemo::permiteCredencialesConocidas()): else:\n".$siembra."\nendif;")],
    'bloque positivo que delega en un método' => [$run("if (EntornoDeDemo::permiteCredencialesConocidas()) {\n\$this->m();\n}")."\nprivate function m(): void {\n".$siembra."\n}"],
    'isProduction negado en OR con la guarda negada' => [$run("if (! app()->isProduction() || ! EntornoDeDemo::permiteCredencialesConocidas()) {\n".$siembra."\n}")],
    'guarda negada en OR con isProduction negado' => [$run("if (! EntornoDeDemo::permiteCredencialesConocidas() || ! app()->isProduction()) {\n".$siembra."\n}")],
    'negado con and' => [$run("if (! EntornoDeDemo::permiteCredencialesConocidas() and false) { return; }\n".$siembra)],
    'negado con xor' => [$run("if (! EntornoDeDemo::permiteCredencialesConocidas() xor true) { return; }\n".$siembra)],
    'negado con ternario' => [$run("if (! EntornoDeDemo::permiteCredencialesConocidas() ? false : true) { return; }\n".$siembra)],
    'negado y comparado con false' => [$run("if (! EntornoDeDemo::permiteCredencialesConocidas() === false) { return; }\n".$siembra)],
    'negado con OR y luego AND' => [$run("if (! EntornoDeDemo::permiteCredencialesConocidas() || true && false) { return; }\n".$siembra)],
    'positivo con or' => [$run("if (EntornoDeDemo::permiteCredencialesConocidas() or true) {\n".$siembra."\n}")],
    'positivo con ternario' => [$run("if (EntornoDeDemo::permiteCredencialesConocidas() ? true : true) {\n".$siembra."\n}")],
    'goto que salta la salida' => [$run("goto sembrar;\n".$salida."sembrar:\n".$siembra)],
    'goto dentro del bloque positivo' => [$run("goto sembrar;\nif (EntornoDeDemo::permiteCredencialesConocidas()) {\nsembrar:\n".$siembra."\n}")],
    'negado con OR y luego AND en mayúsculas' => [$run("if (! EntornoDeDemo::permiteCredencialesConocidas() || true AND false) { return; }\n".$siembra)],
    'positivo con AND y luego OR en mayúsculas' => [$run("if (EntornoDeDemo::permiteCredencialesConocidas() && true OR true) {\n".$siembra."\n}")],
    'salida anidada con ENDIF en mayúsculas' => [$run("if (false):\nlogger('x');\n".$salida."ENDIF;\n".$siembra)],
    'salida en un else if' => [$run("if (true) {\nlogger('x');\n} else ".$salida.$siembra)],
    'salida en otro método' => [$run($salida)."\nprivate function otra(): void {\n".$siembra."\n}"],
]);

it('sigue aceptando isProduction() en un archivo no exceptuado', function () use ($proyecto, $excepcion, $candado, $ambas, $run, $salida, $siembra): void {
    $proyecto($run($salida.$siembra), $run("if (app()->isProduction()) { return; }\n".$siembra));

    $ambas($candado($excepcion()));
});

it('no acepta la guarda declarada en un archivo no exceptuado', function () use ($proyecto, $candado, $falla, $run, $salida, $siembra): void {
    $proyecto(null, $run($salida.$siembra));

    $falla($candado(), 'LocalSeeder.php');
});

it('resuelve el nombre de la clase de la guarda declarada completa', function (string $uso, string $llamada, bool $pasa) use ($proyecto, $excepcion, $candado, $ambas, $falla, $run, $siembra): void {
    $raiz = $proyecto($run("if (! {$llamada}::permiteCredencialesConocidas()) { return; }\n".$siembra));
    $archivo = $raiz.'/'.ARCHIVO;
    file_put_contents($archivo, str_replace('use Muni\\Demo\\EntornoDeDemo;', $uso, (string) file_get_contents($archivo)));

    $declarado = $candado($excepcion(['guarda' => 'Muni\\Demo\\'.GUARDA]));

    $pasa ? $ambas($declarado) : $falla($declarado, 'DemoSeeder.php');
})->with([
    'importada' => ['use Muni\\Demo\\EntornoDeDemo;', 'EntornoDeDemo', true],
    'con alias' => ['use Muni\\Demo\\EntornoDeDemo as Entorno;', 'Entorno', true],
    'en grupo' => ['use Muni\\Demo\\{Guion, EntornoDeDemo};', 'EntornoDeDemo', true],
    'nombre completo' => ['', '\\Muni\\Demo\\EntornoDeDemo', true],
    'otra clase importada' => ['use Otra\\EntornoDeDemo;', 'EntornoDeDemo', false],
    'otra clase con nombre completo' => ['', '\\Otra\\EntornoDeDemo', false],
    'sin importar: es del namespace del seeder' => ['', 'EntornoDeDemo', false],
    'calificado con el primer segmento importado' => ['use Muni\\Demo;', 'Demo\\EntornoDeDemo', true],
    'relativo al namespace del seeder' => ['use Muni\\Demo\\EntornoDeDemo;', 'namespace\\EntornoDeDemo', false],
]);

it('no deja que un alias disfrace otra clase de la guarda corta', function (string $uso) use ($proyecto, $excepcion, $candado, $falla, $run, $salida, $siembra): void {
    $raiz = $proyecto($run($salida.$siembra));
    $archivo = $raiz.'/'.ARCHIVO;
    file_put_contents($archivo, str_replace('use Muni\\Demo\\EntornoDeDemo;', $uso, (string) file_get_contents($archivo)));

    $falla($candado($excepcion()), 'DemoSeeder.php');
})->with([
    'alias suelto' => ['use App\\Falsa as EntornoDeDemo;'],
    'alias en una lista' => ['use App\\Otra, App\\Falsa as EntornoDeDemo;'],
]);

it('detecta la excepción repetida aunque la ruta se escriba distinto', function () use ($proyecto, $excepcion, $candado, $falla, $run, $salida, $siembra): void {
    $proyecto($run($salida.$siembra));

    $falla($candado([...$excepcion(), ...$excepcion(['archivo' => './'.ARCHIVO])]), 'repetida');
});

it('resuelve un paquete enlazado y lo informa por la ruta declarada', function () use ($proyecto, $excepcion, $candado, $ambas, $falla, $run, $salida, $siembra): void {
    $raiz = $proyecto($run($salida.$siembra));
    $paquete = $raiz.'/vendor/muni-graneros/laravel-muni-demo';
    rename($paquete, $raiz.'/paquete-real');
    symlink($raiz.'/paquete-real', $paquete);

    $ambas($candado($excepcion()));
    $falla($candado(), 'también en producción: '.ARCHIVO);
});

it('escanea una ruta adicional absoluta', function () use ($proyecto, $run, $siembra): void {
    $raiz = $proyecto($run($siembra));
    $candado = new SeedersSinCredencialesEnProduccion(rutasAdicionales: [$raiz.'/'.PAQUETE]);

    expect(fn () => $candado->ningunSeederSiembraCredencialesSinExcluirProduccion())
        ->toThrow(AssertionFailedError::class, 'DemoSeeder.php');
});

it('admite una excepción en la ruta principal y con motivo de 20 caracteres', function () use ($proyecto, $excepcion, $ambas, $run, $salida, $siembra): void {
    $proyecto(null, $run($salida.$siembra));

    $ambas(new SeedersSinCredencialesEnProduccion(excepciones: $excepcion([
        'archivo' => './database/seeders/LocalSeeder.php',
        'motivo' => str_repeat('á', 20),
    ])));
});

it('analiza una sola vez la carpeta repetida', function () use ($proyecto, $run, $siembra): void {
    $proyecto(null, $run($siembra));
    $candado = new SeedersSinCredencialesEnProduccion(rutasAdicionales: ['database/seeders']);

    try {
        $candado->ningunSeederSiembraCredencialesSinExcluirProduccion();
    } catch (AssertionFailedError $error) {
        expect(substr_count($error->getMessage(), 'LocalSeeder.php'))->toBe(1);

        return;
    }

    throw new RuntimeException('el candado no falló');
});

it('acepta la guarda declarada con barra inicial y compara el nombre completo', function () use ($proyecto, $excepcion, $candado, $ambas, $run, $salida, $siembra): void {
    $proyecto($run($salida.$siembra));

    $ambas($candado($excepcion(['guarda' => '\\Muni\\Demo\\'.GUARDA])));
});

it('no da por cubierta la siembra que queda fuera de lo que protege la guarda', function (string $cuerpo) use ($proyecto, $excepcion, $candado): void {
    $proyecto($cuerpo);

    expect(fn () => $candado($excepcion())->laGuardiaDeEntornoVaAntesDeLaPrimeraContrasena())
        ->toThrow(AssertionFailedError::class, 'siembra una contraseña antes de mirar el entorno');
})->with([
    'otro método sin guarda' => [$run($salida.$siembra)."\nprivate function otra(): void {\n".$siembra."\n}"],
    'siembra después del bloque positivo' => [$run("if (EntornoDeDemo::permiteCredencialesConocidas()) {\n".$siembra."\n}\n".$siembra)],
]);

/*
 * La fachada entrega los tres parámetros: sin la ruta principal o sin las
 * excepciones, DemoSeeder queda sin guarda reconocida o no se escanea; sin las
 * rutas adicionales, la excepción de OtroSeeder sale obsoleta.
 */
Candados::seedersSinCredencialesEnProduccion(
    rutaDeSeeders: dirname(__DIR__).'/Fixtures/Cumple/paquete-demo/database/seeders',
    rutasAdicionales: ['paquete-demo/extra/seeders'],
    excepciones: [
        ['archivo' => 'paquete-demo/database/seeders/DemoSeeder.php', 'guarda' => GUARDA, 'motivo' => MOTIVO],
        ['archivo' => 'paquete-demo/extra/seeders/OtroSeeder.php', 'guarda' => GUARDA, 'motivo' => MOTIVO],
    ],
);
