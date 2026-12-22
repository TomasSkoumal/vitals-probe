# vitals-probe

Malý balíček bez závislostí (PHP ≥ 8.1, `ext-json`), který zapíše **stav PHP aplikace** do jednoho JSON souboru
v log adresáři: verzi PHP a rozšíření, vybrané hodnoty `php.ini`, nainstalované composer balíčky, revizi nasazení
a velikosti logů a tempu. Soubor si pak stáhne Vitals spolu s logy.

Ve výstupu **nejsou žádná tajemství** – nikdy proměnné prostředí, konfigurace, hesla ani cesty. Jen bílá listina
položek z tabulky níže.

## Instalace

Balíček je veřejný a je na [Packagistu](https://packagist.org/packages/tomasskoumal/vitals-probe), stačí:

```bash
composer require tomasskoumal/vitals-probe
```

Nepotřebuje VCS repozitář ani přístupový token. Je to běžná závislost (ne `--dev`), protože příkaz poběží i na produkci.

## Použití

```bash
vendor/bin/vitals-status                       # zapíše log/vitals-status.json
vendor/bin/vitals-status --log-dir=private/log # jiný log adresář (relativní cesty od kořene projektu)
vendor/bin/vitals-status --stdout              # jen vypíše JSON, nic nezapisuje
vendor/bin/vitals-status --help
```

| volba | výchozí | význam |
|---|---|---|
| `--project-dir=DIR` | adresář nad `vendor/` | kořen projektu |
| `--log-dir=DIR` | `<projekt>/log` | kam se zapíše `vitals-status.json` |
| `--www-dir=DIR` | – | document root; log adresář uvnitř něj se **odmítne** (kód 2) |
| `--temp-dir=DIR` | `<projekt>/temp` | adresář, jehož velikost se měří |
| `--vendor-dir=DIR` | adresář, ve kterém běží skript | kde je `composer/installed.json` |
| `--revision-file=FILE` | `<projekt>/REVISION`, jinak `.git` | zdroj revize (první řádek, hash nebo tag) |
| `--no-htaccess` | – | nevytvářet `log/.htaccess` |
| `-v`, `--verbose` | – | po zápisu vypíše cestu k souboru |

Při úspěchu skript mlčí (aby cron nechodil e-mailem). Návratové kódy: `0` v pořádku, `1` chyba při běhu
(zápis, neexistující cesta), `2` špatné volby nebo odmítnutý log adresář.

### Nette / Symfony konzole

Příkaz `vitals:status` (stejné volby, `--stdout`, `--no-htaccess`) pro `symfony/console`, tedy i `contributte/console`.
V Nette stačí rozšíření, které výchozí cesty vezme z parametrů aplikace (`rootDir`, `tempDir`, `vendorDir`):

```neon
extensions:
	vitals: VitalsProbe\Bridges\NetteExtension

vitals:
	logDir: %appDir%/../private/log   # nepovinné, výchozí <rootDir>/log
	wwwDir: %rootDir%/public          # nepovinné, výchozí <rootDir>/www
```

**Document root (`wwwDir`).** Nette parametr `%wwwDir%` se v konzoli **nepoužívá**: tam je to adresář spouštěného skriptu
(typicky `bin/`), takže by kontrola, že log adresář není veřejný, nic nekontrolovala. Document root je proto volba `wwwDir`
z konfigurace rozšíření; bez ní se použije `<rootDir>/www`, pokud existuje. Když neexistuje ani to, příkaz stav zapíše,
ale na chybový výstup vypíše varování, že kontrolu nelze provést. Má-li aplikace jiný document root než `www`,
nastav `wwwDir` v konfiguraci (a nepoužívej tam `%wwwDir%`).

```bash
php bin/console vitals:status
```

Bez Nette lze příkaz zaregistrovat ručně: `new VitalsProbe\Bridges\StatusCommand($projectDir, ['log-dir' => '...'])`.
Rozšíření i příkaz se načtou jen když je použiješ, balíček na Nette ani Symfony nezávisí.

### Cron na hostingu

Spouštěj stejnou verzí PHP, jakou běží web (PHP z příkazové řádky se může lišit od webového – ve výstupu je proto `php.sapi`
a `php.version`). Například jednou za hodinu:

```cron
17 * * * *  cd /cesta/k/projektu && /usr/bin/php vendor/bin/vitals-status --log-dir=private/log --www-dir=www
```

Cesta k PHP a zadávání cronu se liší podle hostingu (Váš hosting, SuperHosting): v administraci najdi cestu k PHP
pro požadovanou verzi. Cron bez možnosti `cd` řeš absolutními cestami: `php /cesta/vendor/bin/vitals-status --project-dir=/cesta`.

### Revize nasazení

Do `REVISION` zapiš při deployi hash nebo tag, například `git rev-parse --short HEAD > REVISION`
(v DeployHQ jako SSH příkaz, v GitHub Actions jako krok před nahráním). Bez souboru se zkusí `.git/HEAD`
(jen když je na serveru adresář `.git`). Cokoli jiného než `[A-Za-z0-9._+-]{1,64}` se ignoruje.

## Log adresář nesmí být veřejný

Vitals soubor stahuje přes FTP/SFTP, web ho vydávat nesmí. Balíček to hlídá, ale spoléhej na adresář **mimo document root**:

1. Se `--www-dir` (v Nette z `wwwDir` v konfiguraci rozšíření, jinak z `<rootDir>/www`) se **zápis odmítne**, když log adresář leží v document rootu
   (symlinky a `..` se rozpustí, test je na skutečné cestě).
2. Do log adresáře se vytvoří `.htaccess` s `Require all denied` (Apache; pro Apache 2.2 `Deny from all`),
   **jen když ještě neexistuje** – existující soubor se nikdy nepřepíše. Nginx `.htaccess` nečte, tam je nutné adresář držet mimo web.

Ověření (musí být `403` nebo `404`, nikdy `200`):

```bash
curl -s -o /dev/null -w '%{http_code}\n' https://tvuj-web.cz/log/vitals-status.json
```

Zápis je atomický (dočasný soubor `vitals-status.json.<náhodně>.tmp` a `rename`), čtenář tedy nikdy nevidí rozepsaný soubor.
Soubory `*.tmp` při stahování ignoruj.

## Formát (schema 1)

```json
{
  "schema": 1,
  "generated_at": "2026-12-16T10:00:00+01:00",
  "probe": "vitals-probe/1.0.0",
  "php": { "version": "8.4.14", "sapi": "cli", "extensions": ["curl", "gd", "intl", "…"],
           "ini": { "memory_limit": "256M", "max_execution_time": "0", "upload_max_filesize": "32M",
                    "post_max_size": "32M", "opcache.enable": "1" } },
  "composer": { "installed_mtime": "2026-12-10T14:02:11+01:00", "dev": false,
                "packages": [ { "name": "nette/application", "version": "v3.2.6", "reference": "a1b2c3…" } ] },
  "app": { "revision": "1a2b3c4", "revision_source": "REVISION" },
  "sizes": { "log_bytes": 1234567, "temp_bytes": 89012345 }
}
```

- `php.ini.*` je `null`, když volba v PHP neexistuje (např. `opcache.enable` bez OPcache).
- `composer.dev` je příznak z `installed.json` (`true` = nainstalováno i s dev balíčky), `null` u Composeru 1.
  `composer.*` je prázdné/`null`, když `vendor/composer/installed.json` chybí.
- `app.revision_source` je `REVISION` (název souboru), `git`, nebo `null` bez revize.
- `sizes.*` je `null`, když adresář neexistuje nebo má víc než 500 000 položek. Symlinky se nesledují.

## Vývoj a testy

```bash
composer install
composer test          # PHPStan (level 8) + Nette Tester, na PHP z hostitele
tests/matrix.sh        # PHP 8.1–8.5 v Dockeru, včetně instalace do cizího projektu (path repozitář)
tests/matrix.sh 8.1    # jen vybraná verze
```

`tests/matrix.sh` pro každou verzi sestaví image `php:<verze>-cli` s Composerem, nainstaluje závislosti čistě pro danou verzi,
pustí `composer test` (včetně testů přes skutečný konzolový skript v `bin/`) a nakonec balíček nainstaluje do prázdného projektu a spustí `vendor/bin/vitals-status`
(ověří se tak i spuštění přes proxy skript v `vendor/bin`). Stejnou matici pouští GitHub Actions (`.github/workflows/tests.yml`).

## Licence

MIT.
