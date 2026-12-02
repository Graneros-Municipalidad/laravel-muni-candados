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
