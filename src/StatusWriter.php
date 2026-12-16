<?php

declare(strict_types=1);

namespace VitalsProbe;


/**
 * Zapíše stav do `<logDir>/vitals-status.json` – atomicky (dočasný soubor + rename),
 * a jen mimo document root.
 */
final class StatusWriter
{
	public const FileName = 'vitals-status.json';

	private const Htaccess = <<<'HTACCESS'
		# Vytvořil vitals-probe: soubory v tomto adresáři se nesmí vydávat přes HTTP.
		<IfModule mod_authz_core.c>
			Require all denied
		</IfModule>
		<IfModule !mod_authz_core.c>
			Order deny,allow
			Deny from all
		</IfModule>

		HTACCESS;


	/**
	 * @param array<string, mixed> $status
	 * @return string cesta k zapsanému souboru
	 */
	public static function write(Config $config, array $status): string
	{
		$dir = Fs::resolve($config->logDir);
		if ($config->wwwDir !== null && Fs::isInside($dir, Fs::resolve($config->wwwDir))) {
			throw new ProbeException("Log adresář $dir leží uvnitř document rootu ($config->wwwDir), stav by byl veřejný. Zvol adresář mimo web.", ProbeException::Refused);
		}

		if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
			throw new ProbeException("Log adresář $dir nejde vytvořit.");
		}

		if ($config->htaccess) {
			self::createHtaccess($dir);
		}

		$target = $dir . '/' . self::FileName;
		$tmp = $target . '.' . bin2hex(random_bytes(4)) . '.tmp';
		$written = @file_put_contents($tmp, self::encode($status), LOCK_EX);
		if ($written === false) {
			@unlink($tmp);
			throw new ProbeException("Do $dir nejde zapisovat.");
		}

		@chmod($tmp, 0644);
		if (!@rename($tmp, $target)) {
			@unlink($tmp);
			throw new ProbeException("Soubor $target nejde přepsat.");
		}

		return $target;
	}


	/**
	 * @param array<string, mixed> $status
	 */
	public static function encode(array $status): string
	{
		return json_encode(
			$status,
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR,
		) . "\n";
	}


	/**
	 * Vytvoří `.htaccess` jen když neexistuje (režim `x` je atomický, existující soubor se nikdy nepřepíše).
	 */
	private static function createHtaccess(string $dir): void
	{
		$path = $dir . '/.htaccess';
		if (file_exists($path)) {
			return;
		}

		$handle = @fopen($path, 'x');
		if ($handle === false) {
			if (file_exists($path)) {
				return; // vznikl mezitím jinde
			}
			throw new ProbeException("Nejde vytvořit $path. Chraň adresář jinak a spusť s --no-htaccess.");
		}
		fwrite($handle, self::Htaccess);
		fclose($handle);
	}
}
