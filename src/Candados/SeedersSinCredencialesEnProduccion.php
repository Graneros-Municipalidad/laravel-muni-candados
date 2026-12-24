<?php

declare(strict_types=1);

namespace Muni\Candados\Candados;

use Muni\Candados\Candado;
use PHPUnit\Framework\Assert;
use Symfony\Component\Finder\Finder;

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
 *
 * Un sistema puede además escanear otras carpetas (`rutasAdicionales`, p. ej.
 * los seeders de un paquete en `vendor/`) y declarar excepciones: un archivo,
 * la guarda equivalente que usa y el motivo. La excepción no salta el archivo.
 * La guarda declarada tiene la polaridad CONTRARIA a `isProduction()` —responde
 * `true` solo cuando se puede sembrar— y por eso se acepta únicamente en dos
 * formas, falla cerrado:
 * - salida temprana: `if (! G()) { return; }` (o `throw`) en el nivel superior
 *   de la misma función que siembra;
 * - bloque positivo: `if (G()) { <siembra> }`.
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
     * Lo que queda en la copia plana donde se llama a la guarda declarada.
     */
    private const string MARCA = "\x01";

    /**
     * Una llamada que pregunta si el entorno es producción.
     */
    private const string MIRA_PRODUCCION = <<<'REGEX'
        /(?:\\?(?:Illuminate\\Support\\Facades\\)?App::|app\(\)\s*->\s*|\$this->app\s*->\s*|\$app\s*->\s*)(?:environment\s*\([^)]*['"]production['"][^)]*\)|isProduction\s*\(\s*\))/
        REGEX;

    /**
     * @param  string|null  $rutaDeSeeders  por omisión `database/seeders`
     * @param  list<string>  $rutasAdicionales  otras carpetas de seeders (p. ej. de un paquete en `vendor/`), relativas al proyecto o absolutas
     * @param  list<array<string, mixed>>  $excepciones  cada una con `archivo`, `guarda` y `motivo`
     */
    public function __construct(
        private readonly ?string $rutaDeSeeders = null,
        private readonly array $rutasAdicionales = [],
        private readonly array $excepciones = [],
    ) {}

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

        foreach ($this->seeders() as ['nombre' => $nombre, 'codigo' => $codigo, 'guarda' => $guarda]) {
            $analisis = $this->analizar($codigo, $guarda);

            // Solo interesan los que crean credenciales.
            if ($analisis === null) {
                continue;
            }

            if ($analisis['invertida']) {
                $sinGuardia[] = $nombre.' (guardia invertida)';

                continue;
            }

            if (! $analisis['conGuardia']) {
                $sinGuardia[] = $nombre;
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

        foreach ($this->seeders() as ['nombre' => $nombre, 'codigo' => $codigo, 'guarda' => $guarda]) {
            $analisis = $this->analizar($codigo, $guarda);

            if ($analisis === null || ! $analisis['descubierta']) {
                continue;
            }

            $tardias[] = $nombre.($analisis['sinDeclarada']
                ? ': no llama a la guarda declarada'
                : ': siembra una contraseña antes de mirar el entorno');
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
     * @param  array{clase: string, completa: bool, metodo: string}|null  $guarda  la declarada por una excepción
     * @return array{invertida: bool, conGuardia: bool, descubierta: bool, sinDeclarada: bool}|null
     */
    private function analizar(string $original, ?array $guarda): ?array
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
        $juzgados = [];

        if ($guarda !== null) {
            $declarada = $this->analizarDeclarada($original, $guarda, $siembras);

            if ($declarada === null) {
                return ['invertida' => false, 'conGuardia' => false, 'descubierta' => true, 'sinDeclarada' => true];
            }

            ['juzgados' => $juzgados, 'coberturas' => $coberturas, 'invertida' => $invertida] = $declarada;
            $conGuardia = $this->algunaDentro($siembras, $coberturas);
        }

        preg_match_all('/\bif\s*\(/', $codigo, $ifs, PREG_OFFSET_CAPTURE);

        foreach ($ifs[0] as [$texto, $inicio]) {
            // Los `if` de la guarda declarada ya se juzgaron con sus reglas:
            // `! isProduction() || ! guarda()` no puede contar como guardia.
            if (in_array($inicio, $juzgados, true)) {
                continue;
            }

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

        return ['invertida' => $invertida, 'conGuardia' => $conGuardia, 'descubierta' => $descubierta, 'sinDeclarada' => false];
    }

    /**
     * Los `if` que miran la guarda declarada, o `null` si el código no la llama.
     * Lista cerrada de formas: lo que no calza no cubre nada.
     *
     * @param  array{clase: string, completa: bool, metodo: string}  $guarda
     * @param  list<int>  $siembras
     * @return array{juzgados: list<int>, coberturas: list<array{int, int}>, invertida: bool}|null
     */
    private function analizarDeclarada(string $original, array $guarda, array $siembras): ?array
    {
        // Sin comentarios NI textos: una guarda escrita en un string no protege.
        $plano = $this->marcarGuarda($this->blanquear($original, [
            T_COMMENT, T_DOC_COMMENT, T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML,
        ]), $guarda);

        if (! str_contains($plano, self::MARCA)) {
            return null;
        }

        $juzgados = [];
        $coberturas = [];
        $invertida = false;
        // Con `goto` se puede saltar la salida o entrar al bloque: nada cubre.
        $hayGoto = preg_match('/\bgoto\b/i', $plano) === 1;

        preg_match_all('/\bif\s*\(/i', $plano, $ifs, PREG_OFFSET_CAPTURE);

        foreach ($ifs[0] as [$texto, $inicio]) {
            $abre = $inicio + strlen($texto) - 1;
            $cierra = $this->cierre($plano, $abre, '(', ')');

            if ($cierra === null) {
                continue;
            }

            $condicion = substr($plano, $abre + 1, $cierra - $abre - 1);

            if (! str_contains($condicion, self::MARCA)) {
                continue;
            }

            $juzgados[] = $inicio;
            $cuerpo = $this->cuerpo($plano, $cierra + 1);
            $conLlaves = str_starts_with(ltrim(substr($plano, $cierra + 1)), '{');

            if (preg_match('/!\s*\x01/', $condicion) === 1) {
                if ($this->algunaDentro($siembras, [$cuerpo])) {
                    $invertida = true;
                } elseif (! $hayGoto && $conLlaves
                    && preg_match('/^\s*!\s*\x01\s*(?:\|\|.*)?$/s', $condicion) === 1
                    && preg_match('/&&|\?|\b(?:and|or|xor)\b/i', $condicion) !== 1) {
                    $cobertura = $this->trasLaSalida($plano, $inicio, $cuerpo);

                    if ($cobertura !== null) {
                        $coberturas[] = $cobertura;
                    }
                }

                continue;
            }

            if (! $hayGoto && $conLlaves
                && preg_match('/^\s*\x01\s*(?:&&.*)?$/s', $condicion) === 1
                && preg_match('/\|\||\?|\b(?:or|xor)\b/i', $condicion) !== 1) {
                $coberturas[] = $cuerpo;
            }
        }

        return ['juzgados' => $juzgados, 'coberturas' => $coberturas, 'invertida' => $invertida];
    }

    /**
     * El tramo que protege una salida temprana: desde el fin de su bloque hasta
     * el fin de su función. `null` si la salida no es segura de que se ejecute
     * o de que salga.
     *
     * @param  array{int, int}  $cuerpo
     * @return array{int, int}|null
     */
    private function trasLaSalida(string $plano, int $inicio, array $cuerpo): ?array
    {
        $funcion = $this->funcionQueContiene($plano, $inicio);

        if ($funcion === null) {
            return null;
        }

        [$desde, $hasta] = $funcion;
        $antes = substr($plano, $desde, $inicio - $desde);
        $previo = substr(rtrim($antes), -1);

        // Sentencia de nivel superior: ni anidada, ni colgando de un `else` o
        // de un control sin llaves, ni dentro de la sintaxis alternativa.
        if (substr_count($antes, '{') !== substr_count($antes, '}')
            || ! in_array($previo, ['', '{', '}', ';'], true)
            || preg_match('/\bend(?:if|foreach|for|while|switch|declare)\b/i', substr($plano, $desde, $hasta - $desde)) === 1) {
            return null;
        }

        $salida = substr($plano, $cuerpo[0], $cuerpo[1] - $cuerpo[0]);

        // El bloque sale siempre: sin control de flujo y terminando en return/throw.
        if (preg_match('/[{}]|\b(?:if|else|elseif|for|foreach|while|do|switch|goto)\b/i', $salida) === 1
            || preg_match('/(?:^|;)\s*(?:return|throw)\b[^;]*;\s*$/i', $salida) !== 1) {
            return null;
        }

        return [$cuerpo[1] + 1, $hasta];
    }

    /**
     * El cuerpo de la función (o closure) más interna que contiene la posición.
     *
     * @return array{int, int}|null
     */
    private function funcionQueContiene(string $codigo, int $posicion): ?array
    {
        preg_match_all('/(?<![>:$\w])function\b\s*&?\s*(?:[A-Za-z_\x80-\xff][\w\x80-\xff]*\s*)?\(/i', $codigo, $declaraciones, PREG_OFFSET_CAPTURE);

        $interna = null;

        foreach ($declaraciones[0] as [$texto, $inicio]) {
            $rango = $this->cuerpoTrasParametros($codigo, $inicio + strlen($texto) - 1);

            if ($rango !== null && $posicion >= $rango[0] && $posicion < $rango[1]
                && ($interna === null || $rango[0] > $interna[0])) {
                $interna = $rango;
            }
        }

        return $interna;
    }

    /**
     * Reemplaza cada llamada a la guarda declarada por una marca del mismo
     * largo, resolviendo el nombre de la clase como lo hace PHP.
     *
     * @param  array{clase: string, completa: bool, metodo: string}  $guarda
     */
    private function marcarGuarda(string $plano, array $guarda): string
    {
        $cabecera = preg_split('/\b(?:class|trait|enum|interface)\s+[A-Za-z_]/i', $plano, 2)[0] ?? '';
        $espacio = preg_match('/\bnamespace\s+([^;{\s]+)\s*[;{]/i', $cabecera, $hallado) === 1
            ? strtolower($hallado[1]).'\\'
            : '';
        $importados = $this->importados($cabecera);
        $segmento = '[A-Za-z_\x80-\xff][\w\x80-\xff]*';
        $patron = '/(?<![\w\x80-\xff\\\\$>:])((?:namespace\\\\|\\\\)?(?:'.$segmento.'\\\\)*'.$segmento.')\s*::\s*'.preg_quote($guarda['metodo'], '/').'\s*\(\s*\)/i';

        return (string) preg_replace_callback($patron, function (array $llamada) use ($guarda, $espacio, $importados): string {
            $nombre = strtolower($llamada[1]);

            if (str_starts_with($nombre, '\\')) {
                $nombre = substr($nombre, 1);
            } elseif (str_starts_with($nombre, 'namespace\\')) {
                $nombre = $espacio.substr($nombre, strlen('namespace\\'));
            } else {
                [$primero, $resto] = array_pad(explode('\\', $nombre, 2), 2, null);
                $nombre = isset($importados[$primero])
                    ? $importados[$primero].($resto === null ? '' : '\\'.$resto)
                    : $espacio.$nombre;
            }

            $coincide = $guarda['completa']
                ? $nombre === $guarda['clase']
                : $this->ultimoSegmento($nombre) === $guarda['clase'];

            return $coincide ? str_pad(self::MARCA, strlen($llamada[0])) : $llamada[0];
        }, $plano);
    }

    /**
     * Los `use` de la cabecera: alias (en minúsculas) => nombre completo.
     *
     * @return array<string, string>
     */
    private function importados(string $cabecera): array
    {
        preg_match_all('/\buse\s+([^;]+);/i', $cabecera, $usos);

        $importados = [];

        foreach ($usos[1] as $uso) {
            if (preg_match('/^(?:function|const)\s/i', $uso) === 1) {
                continue;
            }

            $prefijo = '';

            if (preg_match('/^([^{]*)\{(.*)\}\s*$/s', $uso, $grupo) === 1) {
                [, $prefijo, $uso] = $grupo;
            }

            foreach (explode(',', $uso) as $elemento) {
                $partes = preg_split('/\s+as\s+/i', trim($elemento)) ?: [''];
                $nombre = strtolower(ltrim(trim($prefijo).$partes[0], '\\'));
                $alias = strtolower($partes[1] ?? $this->ultimoSegmento($nombre));

                if ($alias !== '') {
                    $importados[$alias] = $nombre;
                }
            }
        }

        return $importados;
    }

    private function ultimoSegmento(string $nombre): string
    {
        $segmentos = explode('\\', $nombre);

        return end($segmentos);
    }

    /**
     * El código con cada comentario reemplazado por espacios de su largo: los
     * desplazamientos siguen comparables con el original.
     */
    private function sinComentarios(string $codigo): string
    {
        return $this->blanquear($codigo, [T_COMMENT, T_DOC_COMMENT]);
    }

    /**
     * @param  list<int>  $tipos
     */
    private function blanquear(string $codigo, array $tipos): string
    {
        $limpio = '';

        foreach (token_get_all($codigo) as $token) {
            if (is_string($token)) {
                $limpio .= $token;

                continue;
            }

            $limpio .= in_array($token[0], $tipos, true)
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

        return $this->cuerpoTrasParametros($codigo, $declaracion[0][1] + strlen($declaracion[0][0]) - 1);
    }

    /**
     * El cuerpo de la función cuyos parámetros abren en `$abre`, si lo tiene.
     *
     * @return array{int, int}|null
     */
    private function cuerpoTrasParametros(string $codigo, int $abre): ?array
    {
        $parametros = $this->cierre($codigo, $abre, '(', ')');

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
     * Los seeders de la carpeta principal y de las adicionales, cada uno una
     * sola vez, con la guarda que su excepción declare.
     *
     * @return list<array{nombre: string, codigo: string, guarda: array{clase: string, completa: bool, metodo: string}|null}>
     */
    private function seeders(): array
    {
        $excepciones = $this->excepciones();
        $carpetas = [[$this->rutaDeSeeders ?? $this->ruta('database/seeders'), null]];

        foreach ($this->rutasAdicionales as $adicional) {
            $carpetas[] = [$this->absoluta($adicional), rtrim($adicional, '/')];
        }

        $seeders = [];
        $vistos = [];

        foreach ($carpetas as [$ruta, $declarada]) {
            if (! is_dir($ruta)) {
                Assert::fail("no existe el directorio de seeders «{$ruta}»");
            }

            foreach (Finder::create()->files()->in($ruta)->name('*.php')->sortByName() as $archivo) {
                $real = (string) $archivo->getRealPath();

                if (isset($vistos[$real])) {
                    continue;
                }

                $vistos[$real] = true;
                $seeders[] = [
                    'nombre' => $declarada === null ? $archivo->getFilename() : $declarada.'/'.$archivo->getRelativePathname(),
                    'codigo' => $archivo->getContents(),
                    'guarda' => $excepciones[$real]['guarda'] ?? null,
                ];
            }
        }

        // Una excepción que ya no aplica se borra: si no, la lista se pudre.
        foreach ($excepciones as $real => $excepcion) {
            if (! isset($vistos[$real])) {
                Assert::fail("excepción obsoleta: {$excepcion['archivo']} (no está entre los seeders escaneados)");
            }
        }

        return $seeders;
    }

    /**
     * Las excepciones declaradas, validadas, por ruta real.
     *
     * @return array<string, array{archivo: string, guarda: array{clase: string, completa: bool, metodo: string}}>
     */
    private function excepciones(): array
    {
        $validas = [];

        foreach ($this->excepciones as $excepcion) {
            $archivo = $excepcion['archivo'] ?? null;

            if (! is_string($archivo) || $archivo === '') {
                Assert::fail('excepción sin archivo');
            }

            $guarda = $this->guarda($excepcion['guarda'] ?? null);

            if ($guarda === null) {
                Assert::fail("excepción con guarda inválida (se espera «Clase::metodo()»): {$archivo}");
            }

            $motivo = $excepcion['motivo'] ?? null;

            if (! is_string($motivo) || mb_strlen(trim($motivo)) < 20) {
                Assert::fail("excepción sin motivo suficiente (mínimo 20 caracteres): {$archivo}");
            }

            $real = realpath($this->absoluta($archivo));

            if ($real === false || ! is_file($real)) {
                Assert::fail("excepción obsoleta: {$archivo}");
            }

            if (isset($validas[$real])) {
                Assert::fail("excepción repetida: {$archivo}");
            }

            $validas[$real] = ['archivo' => $archivo, 'guarda' => $guarda];
        }

        return $validas;
    }

    /**
     * @return array{clase: string, completa: bool, metodo: string}|null
     */
    private function guarda(mixed $declarada): ?array
    {
        if (! is_string($declarada)
            || preg_match('/^(\\\\?(?:[A-Za-z_]\w*\\\\)*[A-Za-z_]\w*)::([A-Za-z_]\w*)\(\)$/D', $declarada, $partes) !== 1) {
            return null;
        }

        $clase = strtolower(ltrim($partes[1], '\\'));
        $metodo = strtolower($partes[2]);

        // `isProduction()` y `environment()` tienen la polaridad contraria, y
        // `self`/`static`/`parent` serían un método del propio seeder.
        if (in_array($clase, ['self', 'static', 'parent'], true) || in_array($metodo, ['isproduction', 'environment'], true)) {
            return null;
        }

        return ['clase' => $clase, 'completa' => str_contains($partes[1], '\\'), 'metodo' => $metodo];
    }

    private function absoluta(string $ruta): string
    {
        return str_starts_with($ruta, '/') ? $ruta : $this->ruta($ruta);
    }
}
