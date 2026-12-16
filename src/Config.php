<?php

declare(strict_types=1);

namespace VitalsProbe;


/**
 * Kam probe sahá a kam píše. Všechny cesty jsou absolutní a normalizované.
 */
final class Config
{
	/** @var list<string> názvy voleb s cestou (CLI `--log-dir=…`, volby Symfony příkazu i klíče Nette konfigurace) */
	public const PathOptions = ['log-dir', 'temp-dir', 'vendor-dir', 'www-dir', 'revision-file'];


	public function __construct(
		public readonly string $projectDir,
		public readonly string $logDir,
		public readonly string $tempDir,
		public readonly string $vendorDir,
		public readonly ?string $wwwDir = null,
		public readonly ?string $revisionFile = null,
		public readonly bool $htaccess = true,
	) {
	}


	/**
	 * Výchozí hodnoty: log `<projekt>/log`, temp `<projekt>/temp`, vendor `<projekt>/vendor`,
	 * revize ze souboru `<projekt>/REVISION` (nebo z `.git`). Relativní cesty se berou od adresáře projektu,
	 * ne od aktuálního adresáře (cron hostingu obvykle běží v domovském adresáři).
	 *
	 * @param array<string, string|bool|null> $options klíče z {@see self::PathOptions} a `htaccess` (bool)
	 */
	public static function fromOptions(string $projectDir, array $options = []): self
	{
		$real = realpath($projectDir);
		if ($real === false || !is_dir($real)) {
			throw new ProbeException("Adresář projektu neexistuje: $projectDir");
		}
		$project = Fs::normalize($real);

		$path = static function (string $key, ?string $default) use ($options, $project): ?string {
			$value = $options[$key] ?? null;
			if (is_string($value) && $value !== '') {
				return Fs::absolute($value, $project);
			}
			return $default;
		};

		return new self(
			projectDir: $project,
			logDir: $path('log-dir', $project . '/log') ?? $project . '/log',
			tempDir: $path('temp-dir', $project . '/temp') ?? $project . '/temp',
			vendorDir: $path('vendor-dir', $project . '/vendor') ?? $project . '/vendor',
			wwwDir: $path('www-dir', null),
			revisionFile: $path('revision-file', null),
			htaccess: ($options['htaccess'] ?? true) !== false,
		);
	}
}
