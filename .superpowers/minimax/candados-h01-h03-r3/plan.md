# Plan candados-h01-h03-r3 — rehacer con evidencia limpia el cierre de H-01, H-02 y H-03 (laravel-muni-candados)

Rama: `bugfix/claude-candados-h01-h03-r2-20261202` (el nombre de la rama se conserva), creada desde `origin/develop` @ `b975e15` (comprobado con
`git ls-remote origin develop` el 2026-12-02). Worktree: `/home/cesar/ai-worktrees/laravel-muni-candados-h01h03-r2`.
Repo: `Graneros-Municipalidad/laravel-muni-candados` (paquete municipal; **no** es `hefesto-laravel-candados`).

`S=/home/cesar/.claude/skills/minimax-con-arquitecto-claude/scripts` en todos los comandos de abajo.

## Por qué existe este plan (r3)

**r3 reemplaza a r2.** El constructor de `candados-h01-h03-r2` (plan sellado sobre `dace6c3`) lanzó el rojo de la
Tarea 1 en primer plano; `carga-segura` esperó cupo más de 10 minutos y el tope de 600 s de la herramienta de
shell lo mató, dejando un `### VERIFICAR inicio tarea=1 rojo=1` sin `fin` en
`.superpowers/minimax/candados-h01-h03-r2/verificacion.txt`. Paró bien y escribió `bloqueo.md`. No hubo commits;
el arquitecto devolvió el índice y `tests/` a `b975e15`. Los archivos de `candados-h01-h03-r2/` **no se tocan**
(ni se editan, ni se borran, ni se renombran). La única diferencia de fondo de r3 es el **protocolo de ejecución
desacoplada** de la sección «Reglas para el constructor», que evita que el tope de la herramienta corte un bloque.

### Antecedente (por qué existió r2)

El slug anterior, `candados-h01-h03` (rama `bugfix/claude-candados-h01-h03-20261201`, worktree
`/home/cesar/ai-worktrees/laravel-muni-candados-h01h03`), escribió código correcto pero su evidencia quedó
alterada: dos corridas solapadas de PHPStan dejaron bloques `### VERIFICAR inicio` sin `fin`, el archivo se
archivó como `verificacion-ronda1.txt` y la ronda 2 no repitió los rojos. El coordinador decidió rehacerlo con
slug nuevo y **evidencia desde cero**: rojos con `verificar.sh … --rojo`, verdes puntuales y verificación final.

**El slug viejo no se toca**: ni su `verificacion.txt`, ni `verificacion-ronda1.txt`, ni su plan, ni su worktree
ni su rama. No se renombran ni se archivan. Este plan vive en otro worktree y no los ve.

**Se reutiliza el código ya escrito** (decisión declarada): los archivos de la rama vieja se traen con
`git checkout <sha> -- <ruta>`, en el orden TDD, para que el rojo se mida sobre el `src/` de `b975e15` y el verde
sobre el `src/` reutilizado. Commits de origen (rama vieja, ya en el repositorio local):

| Tarea | Commit | Contenido |
|---|---|---|
| 1 (H-01) | `596ab8a` | `src/Candados/NingunResourceSinAutorizacion.php` + su test + 10 fixtures |
| 2 (H-02) | `ef364b4` | `src/Candados/SeedersSinCredencialesEnProduccion.php` + su test |
| 3 (H-03) | `52c5c0a` | `src/Candados/NadieEmiteCookieDeRecordar.php` + su test |
| final | `75c803c` | `CHANGELOG.md` (sección `[Sin publicar]` → `### Seguridad`) |

Los tests y fixtures de esos commits son **idénticos byte a byte** a los literales del plan sellado
`candados-h01-h03` (`git show 54fc91a:.superpowers/minimax/candados-h01-h03/plan.md` y `40aebe0`), salvo
`tests/Candados/NingunResourceSinAutorizacionTest.php`, que solo difiere en el orden alfabético de tres `use`
(lo ordenó Pint). Lo comprobó el arquitecto el 2026-12-02 extrayendo los bloques del plan viejo y comparándolos
con `git show 75c803c:<ruta>`. Los tres rojos (5, 12 y 13 fallos) los volvió a medir el arquitecto el 2026-12-02
en este worktree sobre `b975e15`, con los tests traídos por `git checkout` y los mismos comandos por
`carga-segura`; después devolvió el árbol a la base (`git status` limpio antes de commitear este plan).

## Diagnóstico

Confirmado sobre `b975e15` (detalle completo y con Filament 5.12.4 en el plan viejo, sección «Diagnóstico»):

### H-01 `src/Candados/NingunResourceSinAutorizacion.php`
- `:82` `if (Gate::getPolicyFor($modelo) !== null) { continue; }`: basta que exista una policy, tenga o no el
  método de cada habilidad. Filament (`vendor/filament/filament/src/helpers.php:62` y `:92`) solo consulta la
  policy si `method_exists($policy, $accion)`; si no, y el panel no es estricto, concede (`Response::allow()`).
- `:86` y `:130-139` `declaraSuPropioCanViewAny()`: basta sobreescribir `canViewAny()`; `canDelete()` sobreescrito
  tampoco protege borrar (Filament 5.12 usa `getDeleteAuthorizationResponse()` directo).

### H-02 `src/Candados/SeedersSinCredencialesEnProduccion.php`
- `:26` `SIEMBRA = 'Hash::make('`: no ve `User::factory()->create()`, `bcrypt(`, `'password' => '…'` ni
  `DB::table('users')->insert(...)`.
- `:31` `GUARDIAS` y `:116-129`: la guardia vale por la mera presencia de la cadena (invertida, en un comentario o
  en un docblock también).

### H-03 `src/Candados/NadieEmiteCookieDeRecordar.php`
- `:26-31` `PATRONES`: no ven `Auth::login($u, true)`, `auth()->login($u, true)`, `Auth::loginUsingId($id, true)`,
  `Auth::attempt([...], …)`, el `LoginForm` de Breeze, `remember: $variable` ni `attemptWhen(…, …, true)`.
- `:56` regex sobre texto crudo (un comentario da rojo falso); `:71` no recorre `resources/views` (Volt).

## Patrones de diseño (Refactoring Guru)

- ¿La solución amerita un patrón de diseño? **No**: son tres arreglos de causa en tres candados independientes (reglas de detección más precisas), sin tres variantes de un mismo comportamiento ni acoplamiento probado.

## Reglas para el constructor (todas las tareas)

- Trabajar **solo** en `/home/cesar/ai-worktrees/laravel-muni-candados-h01h03-r2`. No abrir, leer para editar ni
  tocar `/home/cesar/ai-worktrees/laravel-muni-candados-h01h03` (slug viejo), ni
  `~/ai-worktrees/hefesto-laravel-candados-h01-h03` (otro repo, otra entidad).
- **No se escribe código a mano.** Cada archivo sale de `git -c core.fsmonitor= checkout <sha> -- <rutas>` con el
  sha y las rutas exactas de la tarea. Si un comando sale distinto de lo esperado, se escribe `bloqueo.md` en
  `.superpowers/minimax/candados-h01-h03-r3/` con la salida literal y se para: no se edita ningún archivo para que
  pase.
- La evidencia se registra **solo** con `bash $S/verificar.sh candados-h01-h03-r3 <N|final> [--rojo] '<comando>'`,
  con el comando **literal** de este plan, **de a uno, nunca dos a la vez**.
- **Protocolo de ejecución desacoplada (obligatorio para TODA llamada a `verificar.sh`):** `carga-segura` puede
  esperar cupo más de 10 minutos y la herramienta de shell mata lo que pase de 600 s. Por eso cada
  `verificar.sh` se lanza desacoplado de la herramienta y luego se espera a que termine:
  1. Lanzar (una sola llamada de shell, vuelve al instante), con `<id>` = `t1-rojo`, `t1-verde`, `t2-rojo`,
     `t2-verde`, `t3-rojo`, `t3-verde`, `final-diff`, `final-rtf`, `final-upd`:
     `D=.superpowers/minimax/candados-h01-h03-r3; setsid nohup bash $S/verificar.sh candados-h01-h03-r3 <N|final> [--rojo] '<comando literal>' > $D/<id>.out 2>&1 < /dev/null & echo $! > $D/<id>.pid`
  2. Esperar, en llamadas de shell sucesivas con timeout de 590000 ms, hasta que el proceso termine:
     `D=.superpowers/minimax/candados-h01-h03-r3; P=$(cat $D/<id>.pid); for i in $(seq 1 55); do kill -0 $P 2>/dev/null || break; sleep 10; done; kill -0 $P 2>/dev/null && echo SIGUE || echo TERMINO`
     Si dice `SIGUE`, repetir la misma llamada de espera (nunca relanzar el paso 1). Solo con `TERMINO` se pasa
     al siguiente paso del plan.
  3. Confirmar el resultado con `tail -n 5 $D/<id>.out` y la última línea `### VERIFICAR fin` de
     `$D/verificacion.txt` (solo lectura: `grep '### VERIFICAR fin' $D/verificacion.txt | tail -n 1`).
  Prohibido matar ese proceso (ni por PID ni por patrón). Los `.out` y `.pid` son archivos auxiliares permitidos
  en `$D`; no son evidencia y no reemplazan a `verificacion.txt`.
- `verificacion.txt` es **de solo anexar**: prohibido editarlo, truncarlo, borrarlo, renombrarlo, archivarlo,
  copiarlo o escribirle con `tee`/`>`/`>>`. Solo `verificar.sh` escribe ahí. Si un bloque queda cortado, se
  escribe `bloqueo.md` y se para (lo resuelve el arquitecto con un slug nuevo).
- **Sin Docker** (no hay línea de Docker permitido en este plan): ni `docker`, ni `docker compose`, ni `podman`.
- Prohibido exportar, pasar o modificar `CARGA_MAX_*` ni ninguna variable o archivo que afloje `carga-segura`
  (`~/.config/carga-segura.max` incluido).
- **Sin carga en el Xeon:** nada de suite completa, PHPStan, Pint sobre todo el repo, E2E, builds ni
  `composer install/update`. Solo los tests puntuales y los escáneres de abajo, todos por `/home/cesar/bin/carga-segura`.
  PHPStan nivel 8, Pint y la suite completa los corre el CI del PR (el arquitecto registra esa evidencia).
- `vendor/` y `composer.lock` ya están en el worktree (copiados del worktree viejo, mismo `composer.json`) con el
  descubrimiento de Testbench hecho. No correr `composer`.
- Commits: uno por tarea, `git -c core.fsmonitor= commit --only -- <rutas de la tarea>`, mensaje en español con el
  porqué, **sin** `Co-Authored-By` ni ninguna atribución a IA. Nunca `--no-verify`. Sin push, PR, merge ni tag:
  lo hace el arquitecto.
- No tocar `.env`, `.githooks/`, `~/.claude` ni el arnés de la skill.
- Antes de cada tarea, `export PATH="/home/cesar/bin:/home/cesar/.local/bin:/home/cesar/.claude/bin:$PATH"`
  (los escáneres viven en `/usr/local/bin`).

## Tarea 1 — H-01: exigir cada habilidad, no solo que exista una policy

**Archivos (todos desde `596ab8a`):**
- Test y fixtures: `tests/Candados/NingunResourceSinAutorizacionTest.php`,
  `tests/Fixtures/App/Policies/PoliticaDeOtroModeloDePaquete.php`, `tests/Fixtures/App/Policies/PoliticaSoloDeLectura.php`,
  `tests/Fixtures/App/Policies/PoliticaConPapelera.php`, `tests/Fixtures/App/Models/ModeloConPapelera.php`,
  `tests/Fixtures/App/Filament/Resources/ResourceConPolicyDeSoloLectura.php`,
  `tests/Fixtures/App/Filament/Resources/ResourceConPapelera.php`,
  `tests/Fixtures/App/Filament/Resources/ResourceSinPolicyConAutorizacionPropia.php`,
  `tests/Fixtures/App/Filament/Resources/ResourceConSoloCanDelete.php`,
  `tests/Fixtures/App/Filament/Resources/ResourceSinComprobarPolicy.php`,
  `tests/Fixtures/App/Filament/Resources/ResourceSinPolicyConCanViewAnyPropio.php`.
- Código: `src/Candados/NingunResourceSinAutorizacion.php`.

**Test de aceptación:** el archivo completo `tests/Candados/NingunResourceSinAutorizacionTest.php` tal como está en
`596ab8a` (15 tests; es el literal de la Tarea 1 del plan sellado `candados-h01-h03`, con los `use` ordenados).
Contrato que fija: una policy registrada tiene que tener el método de cada habilidad (`viewAny`, `view`, `create`,
`update`, `delete`, `deleteAny`; más `restore`, `restoreAny`, `forceDelete`, `forceDeleteAny` si el modelo usa
`SoftDeletes`), o el Resource sobreescribir el método por donde Filament 5.12 pregunta (`canViewAny/canView/canCreate/canEdit`
o `get<Habilidad>AuthorizationResponse()`; **no** `canDelete*`); se dan por cubiertos el panel con
`strictAuthorization()` y el Resource con `checkPolicyExistence(false)`; el fallo nombra Resource, modelo, policy
y solo las habilidades que faltan.

**Pasos y verificación (literales, en este orden):**
1. `git -c core.fsmonitor= checkout 596ab8a -- tests/Candados/NingunResourceSinAutorizacionTest.php tests/Fixtures/App/Policies/PoliticaDeOtroModeloDePaquete.php tests/Fixtures/App/Policies/PoliticaSoloDeLectura.php tests/Fixtures/App/Policies/PoliticaConPapelera.php tests/Fixtures/App/Models/ModeloConPapelera.php tests/Fixtures/App/Filament/Resources/ResourceConPolicyDeSoloLectura.php tests/Fixtures/App/Filament/Resources/ResourceConPapelera.php tests/Fixtures/App/Filament/Resources/ResourceSinPolicyConAutorizacionPropia.php tests/Fixtures/App/Filament/Resources/ResourceConSoloCanDelete.php tests/Fixtures/App/Filament/Resources/ResourceSinComprobarPolicy.php tests/Fixtures/App/Filament/Resources/ResourceSinPolicyConCanViewAnyPropio.php`
2. Rojo (con `src/` todavía en `b975e15`):
   `bash $S/verificar.sh candados-h01-h03-r3 1 --rojo '/home/cesar/bin/carga-segura candados-r3-t1 -- env XDEBUG_MODE=off ./vendor/bin/pest tests/Candados/NingunResourceSinAutorizacionTest.php'`
   Esperado: `verificar.sh` sale 0 y el bloque dice `exit=` distinto de 0, con **5 failed, 10 passed**.
3. `git -c core.fsmonitor= checkout 596ab8a -- src/Candados/NingunResourceSinAutorizacion.php`
4. Verde: `bash $S/verificar.sh candados-h01-h03-r3 1 '/home/cesar/bin/carga-segura candados-r3-t1 -- env XDEBUG_MODE=off ./vendor/bin/pest tests/Candados/NingunResourceSinAutorizacionTest.php'` → exit 0, 15 passed.
5. Commit con las 12 rutas de los pasos 1 y 3: `fix(candados): NingunResourceSinAutorizacion exige cada habilidad, no solo que exista una policy`.

**Criterios de aceptación:** rojo registrado antes del código con 5 fallos; verde con los 15 tests; el commit
contiene exactamente esas 12 rutas.

## Tarea 2 — H-02: reconocer más formas de sembrar y validar la guardia por su sentido

**Archivos (desde `ef364b4`):** test `tests/Candados/SeedersSinCredencialesEnProduccionTest.php`; código
`src/Candados/SeedersSinCredencialesEnProduccion.php`.

**Test de aceptación:** el archivo completo del test tal como está en `ef364b4` (idéntico al literal de la Tarea 2
del plan viejo): los 5 tests de siempre más 11 casos que tienen que fallar (factory de `User`/`Usuario`, `bcrypt`,
contraseña en claro, `insert` directo, guardia invertida con `environment('production')` y con `isProduction()`,
guardia solo en comentario o docblock, lista negada sin `production`, `if` negado que no envuelve la siembra), uno
de siembra fuera del `if` negado y 6 formas legítimas que tienen que seguir pasando.

**Pasos y verificación (literales, en este orden):**
1. `git -c core.fsmonitor= checkout ef364b4 -- tests/Candados/SeedersSinCredencialesEnProduccionTest.php`
2. Rojo: `bash $S/verificar.sh candados-h01-h03-r3 2 --rojo '/home/cesar/bin/carga-segura candados-r3-t2 -- env XDEBUG_MODE=off ./vendor/bin/pest tests/Candados/SeedersSinCredencialesEnProduccionTest.php'`
   Esperado: **12 failed, 11 passed**.
3. `git -c core.fsmonitor= checkout ef364b4 -- src/Candados/SeedersSinCredencialesEnProduccion.php`
4. Verde: `bash $S/verificar.sh candados-h01-h03-r3 2 '/home/cesar/bin/carga-segura candados-r3-t2 -- env XDEBUG_MODE=off ./vendor/bin/pest tests/Candados/SeedersSinCredencialesEnProduccionTest.php'` → exit 0, 23 passed.
5. Commit con las 2 rutas: `fix(candados): SeedersSinCredencialesEnProduccion reconoce más siembras y valida la guardia por su sentido`.

**Criterios de aceptación:** rojo con 12 fallos antes del código; verde con los 23 casos; commit con esas 2 rutas.

## Tarea 3 — H-03: ver las llamadas por sus argumentos, sin comentarios, y recorrer las vistas Volt

**Archivos (desde `52c5c0a`):** test `tests/Candados/NadieEmiteCookieDeRecordarTest.php`; código
`src/Candados/NadieEmiteCookieDeRecordar.php`.

**Test de aceptación:** el archivo completo del test tal como está en `52c5c0a` (idéntico al literal de la Tarea 3
del plan viejo): 4 tests de siempre, 11 formas que piden la cookie y tienen que fallar (posicional, array literal,
LoginForm de Breeze, `remember:` con variable, nombre completo con `TRUE`, `guard()->login`, `attemptWhen`,
`Filament::auth()->login`, varias líneas), 10 que no (sin segundo argumento, `false`, `RateLimiter::attempt`,
`$limitador->attempt`, comentario, cadena, declaración de método), Volt en `resources/views` y proyecto sin vistas.

**Pasos y verificación (literales, en este orden):**
1. `git -c core.fsmonitor= checkout 52c5c0a -- tests/Candados/NadieEmiteCookieDeRecordarTest.php`
2. Rojo: `bash $S/verificar.sh candados-h01-h03-r3 3 --rojo '/home/cesar/bin/carga-segura candados-r3-t3 -- env XDEBUG_MODE=off ./vendor/bin/pest tests/Candados/NadieEmiteCookieDeRecordarTest.php'`
   Esperado: **13 failed, 14 passed**.
3. `git -c core.fsmonitor= checkout 52c5c0a -- src/Candados/NadieEmiteCookieDeRecordar.php`
4. Verde: `bash $S/verificar.sh candados-h01-h03-r3 3 '/home/cesar/bin/carga-segura candados-r3-t3 -- env XDEBUG_MODE=off ./vendor/bin/pest tests/Candados/NadieEmiteCookieDeRecordarTest.php'` → exit 0, 27 passed.
5. Commit con las 2 rutas: `fix(candados): NadieEmiteCookieDeRecordar lee las llamadas por sus argumentos, sin comentarios y en Volt`.

**Criterios de aceptación:** rojo con 13 fallos antes del código; verde con los 27 casos; commit con esas 2 rutas.

## Tarea final — verificación de cierre (constructor)

1. `git -c core.fsmonitor= checkout 75c803c -- CHANGELOG.md` y commit solo de esa ruta:
   `docs(changelog): registra el cierre de los falsos verdes H-01, H-02 y H-03`.
2. Comandos (literales, en este orden, de a uno; todos exit 0):
   - `bash $S/verificar.sh candados-h01-h03-r3 final 'git -c core.fsmonitor= diff --exit-code 75c803c -- src tests CHANGELOG.md'`
     (prueba que el código, los tests y el CHANGELOG de esta rama son exactamente los de la rama vieja: no se
     coló nada ni se perdió nada).
   - `bash $S/verificar.sh candados-h01-h03-r3 final '/home/cesar/bin/carga-segura candados-r3-rtf -- red-team-fuzzer --base b975e15 .'`
   - `bash $S/verificar.sh candados-h01-h03-r3 final '/home/cesar/bin/carga-segura candados-r3-upd -- universal-pattern-detector --with-semgrep --base b975e15 .'`
3. `git -c core.fsmonitor= status --porcelain` vacío salvo `.superpowers/`.

## Tarea final — verificación de cierre (arquitecto, después del constructor)

No la corre el constructor. El arquitecto empuja la rama, abre el PR a `develop` y registra el CI como evidencia
de Pint, PHPStan nivel 8 y la suite completa (el CI del repo corre `make check` = pint, stan, test):
`GH_TOKEN="$(gh auth token --user muni-graneros)" bash $S/verificar.sh candados-h01-h03-r3 final 'gh pr checks <N> --watch --fail-fast -R Graneros-Municipalidad/laravel-muni-candados'`,
con todo en `pass`/`skipping` y `headRefOid` igual a `HEAD`. Si el CI falla por un 403 de Composer al clonar
paquetes privados `muni-graneros/...`, se reporta con evidencia y el PR queda abierto: no se tocan secretos.

**Criterios de aceptación (final):** los dos escáneres con salida 0 (un hallazgo alto se reporta en `bloqueo.md`,
no se silencia); `diff --exit-code 75c803c` limpio; árbol limpio; CI del PR en verde estricto.

## Fuera de alcance

- Cualquier cambio de lógica respecto de la rama vieja: este plan solo rehace la evidencia. Si un verde no sale,
  `bloqueo.md` y parar.
- H-04 a H-12 de la auditoría, candados nuevos, `Candados::todos()`.
- El slug viejo `candados-h01-h03` (plan, `verificacion.txt`, `verificacion-ronda1.txt`, logs, rama y worktree).
- `hefesto-laravel-candados` y su worktree (Hefesto, otra sesión).
- `composer.json`, `phpstan.neon`, baseline, `@phpstan-ignore`, `tests/Fixtures/Cumple/`, `tests/Fixtures/NoCumple/`.
- `~/.claude`, el arnés de la skill, `.githooks/`, `.env`, Docker, `CARGA_MAX_*`.
- Push, PR, merge, tag o bump de versión por parte del constructor.

PLAN_LISTO
