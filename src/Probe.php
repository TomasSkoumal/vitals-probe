<?php

declare(strict_types=1);

namespace VitalsProbe;

use DateTimeImmutable;


/**
 * Sesbírá stav aplikace. Výstup obsahuje jen bílou listinu položek níže – žádné proměnné prostředí,
 * konfiguraci, cesty ani hesla.
 */
final class Probe
{
	public const Schema = 1;

	private const Package = 'tomasskoumal/vitals-probe';

	/** @var list<string> hodnoty php.ini, které se vypisují */
	private const IniKeys = ['memory_limit', 'max_execution_time', 'upload_max_filesize', 'post_max_size', 'opcache.enable'];


	public function __construct(
		private readonly Config $config,
	) {
	}


	/**
	 * @return array<string, mixed> struktura schema 1 (viz README)
	 */
	public function collect(?DateTimeImmutable $now = null): array
	{
		return [
			'schema' => self::Schema,
			'generated_at' => ($now ?? new DateTimeImmutable())->format('c'),
			'probe' => 'vitals-probe/' . self::version(),
			'php' => $this->php(),
			'composer' => $this->composer(),
			'app' => $this->app(),
			'sizes' => [
				'log_bytes' => Fs::dirSize($this->config->logDir),
				'temp_bytes' => Fs::dirSize($this->config->tempDir),
			],
		];
	}


	/**
	 * Verze balíčku z Composeru (bez úvodního `v`), mimo Composer `dev`.
	 */
	public static function version(): string
	{
		if (class_exists(\Composer\InstalledVersions::class)) {
			try {
				$version = \Composer\InstalledVersions::getPrettyVersion(self::Package);
				if ($version !== null && $version !== '') {
					return ltrim($version, 'v');
				}
			} catch (\OutOfBoundsException) {
				// balíček není mezi nainstalovanými (např. běží z checkoutu)
			}
		}
		return 'dev';
	}


	/**
	 * @return array<string, mixed>
	 */
	private function php(): array
	{
		$extensions = array_map('strtolower', get_loaded_extensions());
		sort($extensions);

		$ini = [];
		foreach (self::IniKeys as $key) {
			$value = ini_get($key);
			$ini[$key] = $value === false ? null : $value;
		}

		return [
			'version' => PHP_VERSION,
			'sapi' => PHP_SAPI,
			'extensions' => $extensions,
			'ini' => $ini,
		];
	}


	/**
	 * @return array<string, mixed>
	 */
	private function composer(): array
	{
		$file = $this->config->vendorDir . '/composer/installed.json';
		$result = ['installed_mtime' => null, 'dev' => null, 'packages' => []];

		$json = is_file($file) ? @file_get_contents($file) : false;
		if ($json === false) {
			return $result;
		}

		$mtime = @filemtime($file);
		$result['installed_mtime'] = $mtime === false ? null : (new DateTimeImmutable('@' . $mtime))
			->setTimezone((new DateTimeImmutable())->getTimezone())
			->format('c');

		$data = json_decode($json, true);
		if (!is_array($data)) {
			return $result;
		}

		// Composer 2: {"packages": [...], "dev": bool}, Composer 1: rovnou seznam
		$list = isset($data['packages']) && is_array($data['packages']) ? $data['packages'] : $data;
		if (isset($data['dev']) && is_bool($data['dev'])) {
			$result['dev'] = $data['dev'];
		}

		$packages = [];
		foreach ($list as $package) {
			if (!is_array($package) || !isset($package['name'], $package['version'])
				|| !is_string($package['name']) || !is_string($package['version'])) {
				continue;
			}
			$packages[] = [
				'name' => $package['name'],
				'version' => $package['version'],
				'reference' => self::reference($package),
			];
		}
		usort($packages, static fn(array $a, array $b): int => strcmp($a['name'], $b['name']));
		$result['packages'] = $packages;

		return $result;
	}


	/**
	 * @param array<mixed> $package
	 */
	private static function reference(array $package): ?string
	{
		foreach (['source', 'dist'] as $key) {
			$reference = is_array($package[$key] ?? null) ? ($package[$key]['reference'] ?? null) : null;
			if (is_string($reference) && $reference !== '') {
				return $reference;
			}
		}
		return null;
	}


	/**
	 * Revize nasazené aplikace: první řádek souboru REVISION (nebo `--revision-file`), jinak `.git`.
	 *
	 * @return array{revision: ?string, revision_source: ?string}
	 */
	private function app(): array
	{
		$file = $this->config->revisionFile ?? $this->config->projectDir . '/REVISION';
		if (is_file($file) && is_readable($file)) {
			$handle = @fopen($file, 'rb');
			$line = $handle === false ? false : fgets($handle, 256);
			if ($handle !== false) {
				fclose($handle);
			}
			$revision = $line === false ? '' : trim($line);
			// jen krátký bezpečný token (hash, tag), nikdy volný text ze souboru
			if (preg_match('~^[A-Za-z0-9._+-]{1,64}$~', $revision) === 1) {
				return ['revision' => $revision, 'revision_source' => basename($file)];
			}
		}

		$git = $this->gitRevision();
		return ['revision' => $git, 'revision_source' => $git === null ? null : 'git'];
	}


	private function gitRevision(): ?string
	{
		$gitDir = $this->config->projectDir . '/.git';
		$head = is_dir($gitDir) ? @file_get_contents($gitDir . '/HEAD') : false;
		if ($head === false) {
			return null;
		}

		$head = trim($head);
		if (preg_match('~^ref: (refs/[A-Za-z0-9._/-]+)$~', $head, $m) === 1) {
			$ref = $m[1];
			if (str_contains($ref, '..')) {
				return null;
			}
			$hash = is_file($gitDir . '/' . $ref) ? trim((string) @file_get_contents($gitDir . '/' . $ref)) : '';
			if ($hash === '' && is_file($gitDir . '/packed-refs')) {
				foreach (file($gitDir . '/packed-refs', FILE_IGNORE_NEW_LINES) ?: [] as $line) {
					if (str_ends_with($line, ' ' . $ref)) {
						$hash = substr($line, 0, (int) strpos($line, ' '));
						break;
					}
				}
			}
			$head = $hash;
		}

		return preg_match('~^[0-9a-f]{40,64}$~', $head) === 1 ? substr($head, 0, 7) : null;
	}
}
