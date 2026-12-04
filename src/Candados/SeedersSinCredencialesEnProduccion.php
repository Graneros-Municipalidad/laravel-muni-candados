<?php

declare(strict_types=1);

namespace Muni\Candados\Candados;

use Muni\Candados\Candado;
use PHPUnit\Framework\Assert;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Finder\SplFileInfo;

/**
 * Candado de los seeders. Los usuarios de demostración tienen contraseña conocida
 * y uno de ellos es super administrador: en un servidor de producción son una
 * puerta abierta. Y como se siembran con `updateOrCreate`, borrarlos a mano no
 * alcanza — vuelven en la corrida siguiente del seeder.
 *
 * Este candado recorre TODOS los seeders del proyecto, así que sigue protegiendo
 * a los sistemas generados a partir del scaffold cuando agreguen los suyos.
 *
 * Todo se analiza sobre el código SIN comentarios (una guardia en un
 * comentario o un docblock no protege nada). Siembra es cualquiera de:
 * `Hash::make(`, `bcrypt(`, una clave `'password' =>` (contraseña en claro
 * con el cast `hashed`, o un insert directo en `users`) y
 * `User::factory(` / `Usuario::factory(` / `<modelo de auth>::factory(` (el
 * `DatabaseSeeder` por omisión de Laravel 11+).
 *
 * La guardia se valida por su SENTIDO, no por la mera presencia de la cadena:
 * - `if (<mira producción>) { return; }` (o `throw`) es una salida temprana y
 *   cubre las siembras que vienen después;
 * - `if (! <mira producción>) { … }` cubre las siembras de su bloque y de los
 *   métodos `$this->m()` que se llaman desde él; si no envuelve ninguna, no
 *   cuenta;
 * - `if (<mira producción>) { <siembra> }` es una guardia invertida: siembra
 *   justo en producción.
 * «Mira producción» es `app()->environment(…'production'…)`, `isProduction()`
 * o lo mismo vía `App::`, `$this->app` o `$app`; un `environment()` que no
 * nombra `production` no cuenta.
 */
final class SeedersSinCredencialesEnProduccion extends Candado
{
    /**
     * Lo que delata a un seeder que crea credenciales (además de la factory
     * del modelo de usuario, que depende de la configuración).
     *
     * @var list<string>
     */
    private const array SIEMBRAS = [
        '/Hash::make\s*\(/',
        '/\bbcrypt\s*\(/',
        '/[\'"]password[\'"]\s*=>/',
    ];

    /**
     * @var list<string>
     */
    private const array MODELOS_DE_USUARIO = ['User', 'Usuario'];

    /**
     * Una llamada que pregunta si el entorno es producción.
     */
    private const string MIRA_PRODUCCION = <<<'REGEX'
        /(?:\\?(?:Illuminate\\Support\\Facades\\)?App::|app\(\)\s*->\s*|\$this->app\s*->\s*|\$app\s*->\s*)(?:environment\s*\([^)]*['"]production['"][^)]*\)|isProduction\s*\(\s*\))/
        REGEX;

    public function __construct(private readonly ?string $rutaDeSeeders = null) {}

    public function registrar(): void
    {
        $candado = $this;

        it('ningún seeder siembra credenciales sin excluir producción', function () use ($candado): void {
            $candado->ningunSeederSiembraCredencialesSinExcluirProduccion();
        });

        it('la guardia de entorno va antes de la primera contraseña', function () use ($candado): void {
            $candado->laGuardiaDeEntornoVaAntesDeLaPrimeraContrasena();
        });
    }

    public function ningunSeederSiembraCredencialesSinExcluirProduccion(): void
    {
        $sinGuardia = [];

        foreach ($this->seeders() as $archivo) {
            $analisis = $this->analizar($archivo->getContents());

            // Solo interesan los que crean credenciales.
            if ($analisis === null) {
                continue;
            }

            if ($analisis['invertida']) {
                $sinGuardia[] = $archivo->getFilename().' (guardia invertida)';

                continue;
            }

            if (! $analisis['conGuardia']) {
                $sinGuardia[] = $archivo->getFilename();
            }
        }

        Assert::assertSame(
            [],
            $sinGuardia,
            'siembran credenciales también en producción: '.implode(', ', $sinGuardia)
        );
    }

    public function laGuardiaDeEntornoVaAntesDeLaPrimeraContrasena(): void
    {
        // Candado de forma, complementario al de comportamiento: TODA siembra
        // tiene que quedar cubierta por la guardia —después de una salida
        // temprana o dentro del bloque de un `if (! …)`—. Da igual cómo se
        // escriba, lo que no vale es sembrar antes de mirar el entorno, o
        // fuera del bloque que lo mira.
        $tardias = [];

        foreach ($this->seeders() as $archivo) {
            $analisis = $this->analizar($archivo->getContents());

            if ($analisis === null || ! $analisis['descubierta']) {
                continue;
            }

            $tardias[] = $archivo->getFilename().': siembra una contraseña antes de mirar el entorno';
        }

        // Que ningún seeder siembre credenciales es un estado legítimo —no
        // todo sistema tiene un seeder de demo—, pero antes esta aserción
        // vivía DENTRO del bucle, gateada por archivo: sin ningún seeder que
        // sembrara, el bucle corría cero veces y el test quedaba sin ninguna
        // comprobación real. PHPUnit lo marca «risky», que es indistinguible
        // de un candado que pasa por buenas razones —el mismo hueco que dejó
        // pasar una vez el incidente de `public/sw.js` en seguridad-graneros
        // (ver PwaSinRestosDelScaffold)—. Por eso la aserción corre siempre,
        // incondicional después del bucle.
        Assert::assertSame([], $tardias, implode("\n", $tardias));
    }

    /**
     * El análisis de un seeder, o `null` si no siembra credenciales.
     *
     * @return array{invertida: bool, conGuardia: bool, descubierta: bool}|null
     */
    private function analizar(string $original): ?array
    {
        $codigo = $this->sinComentarios($original);
        $siembras = $this->siembras($codigo);

        if ($siembras === []) {
            return null;
        }

        $invertida = false;
        $conGuardia = false;
        $salidas = [];
        $coberturas = [];

        preg_match_all('/\bif\s*\(/', $codigo, $ifs, PREG_OFFSET_CAPTURE);

        foreach ($ifs[0] as [$texto, $inicio]) {
            $abre = $inicio + strlen($texto) - 1;
            $cierra = $this->cierre($codigo, $abre, '(', ')');

            if ($cierra === null) {
                continue;
            }

            $condicion = substr($codigo, $abre + 1, $cierra - $abre - 1);

            if (preg_match(self::MIRA_PRODUCCION, $condicion, $llamada, PREG_OFFSET_CAPTURE) !== 1) {
                continue;
            }

            $cuerpo = $this->cuerpo($codigo, $cierra + 1);

            if (str_ends_with(rtrim(substr($condicion, 0, $llamada[0][1])), '!')) {
                $cobertura = [$cuerpo];
                $bloque = substr($codigo, $cuerpo[0], $cuerpo[1] - $cuerpo[0]);

                preg_match_all('/\$this->(\w+)\s*\(/', $bloque, $llamadas);

                foreach (array_unique($llamadas[1]) as $metodo) {
                    $rango = $this->cuerpoDelMetodo($codigo, $metodo);

                    if ($rango !== null) {
                        $cobertura[] = $rango;
                    }
                }

                if ($this->algunaDentro($siembras, $cobertura)) {
                    $conGuardia = true;
                    array_push($coberturas, ...$cobertura);
                }

                continue;
            }

            if ($this->algunaDentro($siembras, [$cuerpo])) {
                $invertida = true;

                continue;
            }

            if (preg_match('/\b(?:return|throw)\b/', substr($codigo, $cuerpo[0], $cuerpo[1] - $cuerpo[0])) === 1) {
                $conGuardia = true;
                $salidas[] = $inicio;
            }
        }

        $descubierta = false;

        foreach ($siembras as $siembra) {
            $tras = array_filter($salidas, fn (int $salida): bool => $siembra > $salida) !== [];

            if (! $tras && ! $this->algunaDentro([$siembra], $coberturas)) {
                $descubierta = true;
            }
        }

        return ['invertida' => $invertida, 'conGuardia' => $conGuardia, 'descubierta' => $descubierta];
    }

    /**
     * El código con cada comentario reemplazado por espacios de su largo: los
     * desplazamientos siguen comparables con el original.
     */
    private function sinComentarios(string $codigo): string
    {
        $limpio = '';

        foreach (token_get_all($codigo) as $token) {
            if (is_string($token)) {
                $limpio .= $token;

                continue;
            }

            $limpio .= in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)
                ? str_repeat(' ', strlen($token[1]))
                : $token[1];
        }

        return $limpio;
    }

    /**
     * Los desplazamientos de todas las siembras, en orden.
     *
     * @return list<int>
     */
    private function siembras(string $codigo): array
    {
        $modelos = self::MODELOS_DE_USUARIO;

        if (app()->bound('config')) {
            $configurado = config('auth.providers.users.model');

            if (is_string($configurado) && $configurado !== '') {
                $modelos[] = class_basename($configurado);
            }
        }

        $patrones = self::SIEMBRAS;
        $patrones[] = '/\b(?:'.implode('|', array_map(
            fn (string $modelo): string => preg_quote($modelo, '/'),
            array_values(array_unique($modelos)),
        )).')::factory\s*\(/';

        $posiciones = [];

        foreach ($patrones as $patron) {
            preg_match_all($patron, $codigo, $coincidencias, PREG_OFFSET_CAPTURE);

            foreach ($coincidencias[0] as [, $posicion]) {
                $posiciones[] = $posicion;
            }
        }

        $posiciones = array_values(array_unique($posiciones));
        sort($posiciones);

        return $posiciones;
    }

    /**
     * El cuerpo que sigue a una condición: el bloque `{…}` (sin las llaves) o,
     * sin llaves, el texto hasta el siguiente `;`.
     *
     * @return array{int, int}
     */
    private function cuerpo(string $codigo, int $desde): array
    {
        $largo = strlen($codigo);
        $posicion = $desde;

        while ($posicion < $largo && ctype_space($codigo[$posicion])) {
            $posicion++;
        }

        if ($posicion < $largo && $codigo[$posicion] === '{') {
            return [$posicion + 1, $this->cierre($codigo, $posicion, '{', '}') ?? $largo];
        }

        $puntoYComa = strpos($codigo, ';', $desde);

        return [$desde, $puntoYComa === false ? $largo : $puntoYComa + 1];
    }

    /**
     * El cuerpo de `function <metodo>(…) {…}` de este archivo, si existe.
     *
     * @return array{int, int}|null
     */
    private function cuerpoDelMetodo(string $codigo, string $metodo): ?array
    {
        if (preg_match('/\bfunction\s+&?'.preg_quote($metodo, '/').'\s*\(/', $codigo, $declaracion, PREG_OFFSET_CAPTURE) !== 1) {
            return null;
        }

        $parametros = $this->cierre($codigo, $declaracion[0][1] + strlen($declaracion[0][0]) - 1, '(', ')');

        if ($parametros === null) {
            return null;
        }

        $llave = strpos($codigo, '{', $parametros);
        $puntoYComa = strpos($codigo, ';', $parametros);

        if ($llave === false || ($puntoYComa !== false && $puntoYComa < $llave)) {
            return null;
        }

        return [$llave + 1, $this->cierre($codigo, $llave, '{', '}') ?? strlen($codigo)];
    }

    /**
     * La posición del cierre que balancea la apertura en `$abre`.
     */
    private function cierre(string $codigo, int $abre, string $apertura, string $clausura): ?int
    {
        $profundidad = 0;
        $largo = strlen($codigo);

        for ($posicion = $abre; $posicion < $largo; $posicion++) {
            if ($codigo[$posicion] === $apertura) {
                $profundidad++;
            } elseif ($codigo[$posicion] === $clausura && --$profundidad === 0) {
                return $posicion;
            }
        }

        return null;
    }

    /**
     * @param  list<int>  $siembras
     * @param  list<array{int, int}>  $rangos
     */
    private function algunaDentro(array $siembras, array $rangos): bool
    {
        foreach ($siembras as $siembra) {
            foreach ($rangos as [$desde, $hasta]) {
                if ($siembra >= $desde && $siembra < $hasta) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @return list<SplFileInfo>
     */
    private function seeders(): array
    {
        $ruta = $this->rutaDeSeeders ?? $this->ruta('database/seeders');

        if (! is_dir($ruta)) {
            Assert::fail("no existe el directorio de seeders «{$ruta}»");
        }

        $archivos = [];

        foreach (Finder::create()->files()->in($ruta)->name('*.php')->sortByName() as $archivo) {
            $archivos[] = $archivo;
        }

        return $archivos;
    }
}
