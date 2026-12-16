<?php

declare(strict_types=1);

namespace VitalsProbe;


/**
 * Samostatný příkaz `vendor/bin/vitals-status` (bez Symfony konzole).
 *
 * Návratové kódy: 0 v pořádku, 1 chyba při běhu (zápis, cesta), 2 chybné volby nebo odmítnutý log adresář.
 */
final class Cli
{
	private const Help = <<<'TEXT'
		Použití: vitals-status [volby]

		Zapíše stav aplikace do <log-dir>/vitals-status.json.

		  --project-dir=DIR     kořen projektu (výchozí: adresář nad vendor/)
		  --log-dir=DIR         kam zapsat výstup (výchozí: <projekt>/log)
		  --www-dir=DIR         document root; log adresář v něm se odmítne
		  --temp-dir=DIR        adresář pro měření velikosti (výchozí: <projekt>/temp)
		  --vendor-dir=DIR      adresář s Composerem (výchozí: <projekt>/vendor)
		  --revision-file=FILE  soubor s revizí (výchozí: <projekt>/REVISION, jinak .git)
		  --no-htaccess         nevytvářet log/.htaccess (Require all denied)
		  --stdout              vypsat JSON na standardní výstup, nic nezapisovat
		  --verbose, -v         po zápisu vypsat cestu k souboru
		  --version             vypsat verzi
		  --help, -h            tato nápověda

		Relativní cesty se berou od adresáře projektu.

		TEXT;

	private const ValueOptions = ['project-dir', ...Config::PathOptions];

	private const Flags = ['stdout', 'no-htaccess', 'verbose', 'help', 'version'];


	/**
	 * @param list<string> $argv včetně názvu skriptu
	 * @param string $vendorDir adresář vendor, ve kterém běží skript (z něj se odvodí výchozí kořen projektu)
	 * @param resource $out
	 * @param resource $err
	 */
	public static function run(array $argv, string $vendorDir, $out, $err): int
	{
		try {
			$options = self::parse(array_slice($argv, 1));
		} catch (ProbeException $e) {
			fwrite($err, $e->getMessage() . "\n\n" . self::Help);
			return 2;
		}

		if (isset($options['help'])) {
			fwrite($out, self::Help);
			return 0;
		}
		if (isset($options['version'])) {
			fwrite($out, 'vitals-probe/' . Probe::version() . "\n");
			return 0;
		}

		try {
			$explicitProject = is_string($options['project-dir'] ?? null) ? $options['project-dir'] : null;
			$config = Config::fromOptions($explicitProject ?? dirname($vendorDir), [
				...array_intersect_key($options, array_flip(Config::PathOptions)),
				// bez --project-dir se Composer hledá tam, odkud skript běží
				'vendor-dir' => $options['vendor-dir'] ?? ($explicitProject === null ? $vendorDir : null),
				'htaccess' => !isset($options['no-htaccess']),
			]);

			$status = (new Probe($config))->collect();
			if (isset($options['stdout'])) {
				fwrite($out, StatusWriter::encode($status));
				return 0;
			}

			$path = StatusWriter::write($config, $status);
			if (isset($options['verbose'])) {
				fwrite($out, "Zapsáno: $path\n");
			}
			return 0;
		} catch (ProbeException $e) {
			fwrite($err, 'vitals-status: ' . $e->getMessage() . "\n");
			return $e->getCode() === ProbeException::Refused ? 2 : 1;
		} catch (\Throwable $e) {
			fwrite($err, 'vitals-status: ' . $e->getMessage() . "\n");
			return 1;
		}
	}


	/**
	 * @param list<string> $args
	 * @return array<string, string|true>
	 */
	private static function parse(array $args): array
	{
		$options = [];
		for ($i = 0; $i < count($args); $i++) {
			$arg = $args[$i];
			if ($arg === '-h') {
				$options['help'] = true;
				continue;
			}
			if ($arg === '-v') {
				$options['verbose'] = true;
				continue;
			}
			if (!str_starts_with($arg, '--')) {
				throw new ProbeException("Neočekávaný argument: $arg");
			}

			$parts = explode('=', substr($arg, 2), 2);
			$name = $parts[0];
			$value = $parts[1] ?? null;

			if (in_array($name, self::Flags, true)) {
				if ($value !== null) {
					throw new ProbeException("Volba --$name nemá hodnotu.");
				}
				$options[$name] = true;
			} elseif (in_array($name, self::ValueOptions, true)) {
				if ($value === null) {
					$value = $args[++$i] ?? '';
					if ($value === '' || str_starts_with($value, '--')) {
						throw new ProbeException("Volba --$name vyžaduje hodnotu.");
					}
				}
				$options[$name] = $value;
			} else {
				throw new ProbeException("Neznámá volba: --$name");
			}
		}

		return $options;
	}
}
