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
