<?php

declare(strict_types=1);

namespace Muni\Candados\Candados;

use Muni\Candados\Candado;
use PHPUnit\Framework\Assert;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Finder\SplFileInfo;

/**
 * Candado: ningún código del sistema vuelve a pedir la cookie de recordar.
 *
 * La batería no ejercita los caminos de acceso federado —ClaveÚnica, Keycloak—
 * ni cada formulario suelto, así que se mira el código fuente. Un
 * «remember: true», un «Auth::login($usuario, true)» o un
 * «Auth::attempt($this->only([…]), $this->remember)» que reaparezca en app/,
 * en routes/ o en las vistas Volt de resources/views hace fallar la batería
 * nombrando el archivo, en vez de repartir cookies de catorce meses en
 * silencio.
 *
 * Se analiza el código sin comentarios. Además de los patrones de texto, se
 * recorren los tokens: toda llamada a `login`, `loginUsingId`, `attempt` o
 * `attemptWhen` sobre `Auth::` o sobre un receptor que mencione `auth` o
 * `guard` (`auth()->`, `Auth::guard()->`, `$this->guard->`) cuyo argumento de
 * recordar —`remember:` o el posicional— exista y no sea `false` es un
 * hallazgo. `RateLimiter::attempt` o `$limitador->attempt` no lo son.
 */
final class NadieEmiteCookieDeRecordar extends Candado
{
    /**
     * Cada forma conocida de pedir la cookie, con cómo se la describe al fallar.
     */
    private const array PATRONES = [
        '/remember:\s*true/' => 'Auth::login(…, remember: true)',
        '/->boolean\(\s*[\'"]remember[\'"]\s*\)/' => "\$request->boolean('remember')",
        '/Auth::attempt\(\s*\$\w+\s*,/' => 'Auth::attempt($credenciales, …) con segundo argumento',
        '/->attempt\(\s*\$\w+\s*,/' => '->attempt($credenciales, …) con segundo argumento',
    ];

    /**
     * Métodos que reciben el argumento de recordar => su posición (desde 0).
     *
     * @var array<string, int>
     */
    private const array LLAMADAS_DE_ACCESO = [
        'login' => 1,
        'loginusingid' => 1,
        'attempt' => 1,
        'attemptwhen' => 2,
    ];

    /**
     * @param  list<string>|null  $directorios
     */
    public function __construct(private readonly ?array $directorios = null) {}

    public function registrar(): void
    {
        $candado = $this;

        it('ningún código del sistema vuelve a pedir la cookie de recordar', function () use ($candado): void {
            $candado->ningunCodigoDelSistemaVuelveAPedirLaCookieDeRecordar();
        });
    }

    public function ningunCodigoDelSistemaVuelveAPedirLaCookieDeRecordar(): void
    {
        $hallazgos = [];

        foreach ($this->directorios() as $directorio) {
            foreach (Finder::create()->files()->in($directorio)->name('*.php')->sortByName() as $archivo) {
                $tokens = token_get_all($archivo->getContents());
                $contenido = $this->sinComentarios($tokens);

                foreach (self::PATRONES as $patron => $descripcion) {
                    if (preg_match($patron, $contenido) === 1) {
                        $hallazgos[] = $this->nombreLegible($archivo).' → '.$descripcion;
                    }
                }

                foreach ($this->llamadasQuePidenLaCookie($tokens) as $metodo) {
                    $hallazgos[] = $this->nombreLegible($archivo).' → '.$metodo.'(…) con argumento de recordar distinto de false';
                }
            }
        }

        Assert::assertSame([], $hallazgos, "Vuelve a emitirse la cookie de recordar en:\n".implode("\n", $hallazgos));
    }

    /**
     * @return list<string>
     */
    private function directorios(): array
    {
        if ($this->directorios !== null) {
            $directorios = $this->directorios;
        } else {
            $directorios = [$this->ruta('app'), $this->ruta('routes')];

            if (is_dir($this->ruta('resources/views'))) {
                $directorios[] = $this->ruta('resources/views');
            }
        }

        foreach ($directorios as $directorio) {
            if (! is_dir($directorio)) {
                Assert::fail("no existe el directorio «{$directorio}» que había que revisar");
            }
        }

        return $directorios;
    }

    /**
     * @param  list<string|array{0: int, 1: string, 2: int}>  $tokens
     */
    private function sinComentarios(array $tokens): string
    {
        $limpio = '';

        foreach ($tokens as $token) {
            if (is_string($token)) {
                $limpio .= $token;

                continue;
            }

            $limpio .= in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? ' ' : $token[1];
        }

        return $limpio;
    }

    /**
     * Los métodos de acceso (tal como están escritos) llamados con un
     * argumento de recordar distinto de `false`.
     *
     * @param  list<string|array{0: int, 1: string, 2: int}>  $todos
     * @return list<string>
     */
    private function llamadasQuePidenLaCookie(array $todos): array
    {
        $tokens = [];

        foreach ($todos as $token) {
            if (is_string($token)) {
                $tokens[] = [$token, $token];
            } elseif (! in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                $tokens[] = [$token[0], $token[1]];
            }
        }

        $hallazgos = [];

        foreach ($tokens as $i => [$tipo, $texto]) {
            $posicion = self::LLAMADAS_DE_ACCESO[strtolower($texto)] ?? null;

            if ($tipo !== T_STRING || $posicion === null || $i === 0 || ($tokens[$i + 1][0] ?? null) !== '(') {
                continue;
            }

            if (! $this->esDeAutenticacion($tokens, $i - 1)) {
                continue;
            }

            $valor = $this->argumentoDeRecordar($this->argumentos($tokens, $i + 1), $posicion);

            if ($valor !== null && strtolower(trim($valor)) !== 'false') {
                $hallazgos[] = $texto;
            }
        }

        return $hallazgos;
    }

    /**
     * ¿El operador en `$operador` aplica la llamada sobre `Auth::` o sobre un
     * receptor que mencione `auth` o `guard`?
     *
     * @param  list<array{0: int|string, 1: string}>  $tokens
     */
    private function esDeAutenticacion(array $tokens, int $operador): bool
    {
        $nombres = [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE];

        if ($tokens[$operador][0] === T_DOUBLE_COLON) {
            $clase = $tokens[$operador - 1] ?? null;

            if ($clase === null || ! in_array($clase[0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true)) {
                return false;
            }

            $segmentos = explode('\\', $clase[1]);

            return strtolower(end($segmentos)) === 'auth';
        }

        if (! in_array($tokens[$operador][0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR], true)) {
            return false;
        }

        $cadena = [...$nombres, T_VARIABLE, T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON];

        for ($j = $operador - 1; $j >= 0; $j--) {
            [$tipo, $texto] = $tokens[$j];

            if ($tipo === ')') {
                $profundidad = 0;

                for (; $j >= 0; $j--) {
                    if ($tokens[$j][0] === ')') {
                        $profundidad++;
                    } elseif ($tokens[$j][0] === '(' && --$profundidad === 0) {
                        break;
                    }
                }

                continue;
            }

            if (! in_array($tipo, $cadena, true)) {
                break;
            }

            if (in_array($tipo, [...$nombres, T_VARIABLE], true) && preg_match('/auth|guard/i', $texto) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Los argumentos de primer nivel de la llamada cuyo `(` está en `$abre`,
     * cada uno como lista de tokens. Una coma final sin argumento se ignora.
     *
     * @param  list<array{0: int|string, 1: string}>  $tokens
     * @return list<list<array{0: int|string, 1: string}>>
     */
    private function argumentos(array $tokens, int $abre): array
    {
        $argumentos = [];
        $actual = [];
        $profundidad = 0;
        $total = count($tokens);

        for ($j = $abre; $j < $total; $j++) {
            $tipo = $tokens[$j][0];

            if (in_array($tipo, ['(', '[', '{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true)) {
                if ($profundidad++ === 0) {
                    continue;
                }
            } elseif (in_array($tipo, [')', ']', '}'], true)) {
                if (--$profundidad === 0) {
                    break;
                }
            } elseif ($tipo === ',' && $profundidad === 1) {
                $argumentos[] = $actual;
                $actual = [];

                continue;
            }

            $actual[] = $tokens[$j];
        }

        if ($actual !== []) {
            $argumentos[] = $actual;
        }

        return $argumentos;
    }

    /**
     * El texto del argumento de recordar: el nombrado `remember:` si está, si
     * no el posicional; `null` si la llamada no lo pasa.
     *
     * @param  list<list<array{0: int|string, 1: string}>>  $argumentos
     */
    private function argumentoDeRecordar(array $argumentos, int $posicion): ?string
    {
        foreach ($argumentos as $argumento) {
            if (($argumento[0][0] ?? null) === T_STRING && $argumento[0][1] === 'remember' && ($argumento[1][0] ?? null) === ':') {
                return $this->texto(array_slice($argumento, 2));
            }
        }

        return isset($argumentos[$posicion]) ? $this->texto($argumentos[$posicion]) : null;
    }

    /**
     * @param  list<array{0: int|string, 1: string}>  $tokens
     */
    private function texto(array $tokens): string
    {
        return implode(' ', array_column($tokens, 1));
    }

    /**
     * La ruta relativa a la raíz del proyecto cuando el archivo está dentro,
     * para que el fallo nombre `app/Http/…` y no una ruta absoluta.
     */
    private function nombreLegible(SplFileInfo $archivo): string
    {
        $raiz = rtrim($this->raiz(), DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
        $ruta = $archivo->getPathname();

        return str_starts_with($ruta, $raiz) ? substr($ruta, strlen($raiz)) : $ruta;
    }
}
