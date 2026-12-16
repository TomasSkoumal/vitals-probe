<?php

declare(strict_types=1);

namespace VitalsProbe;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;


/**
 * Drobné pomůcky pro cesty a velikosti adresářů.
 */
final class Fs
{
	/**
	 * Zkrátí `.` a `..` a sjednotí oddělovače, na souborový systém nesahá.
	 */
	public static function normalize(string $path): string
	{
		$path = str_replace('\\', '/', $path);
		$prefix = '';
		if (preg_match('~^[A-Za-z]:~', $path) === 1) {
			$prefix = substr($path, 0, 2);
			$path = substr($path, 2);
		}

		$absolute = str_starts_with($path, '/');
		$parts = [];
		foreach (explode('/', $path) as $segment) {
			if ($segment === '' || $segment === '.') {
				continue;
			}
			if ($segment === '..') {
				if ($parts !== [] && end($parts) !== '..') {
					array_pop($parts);
				} elseif (!$absolute) {
					$parts[] = '..';
				}
				continue;
			}
			$parts[] = $segment;
		}

		return $prefix . ($absolute ? '/' : '') . implode('/', $parts);
	}


	public static function isAbsolute(string $path): bool
	{
		return str_starts_with($path, '/') || str_starts_with($path, '\\') || preg_match('~^[A-Za-z]:[/\\\\]~', $path) === 1;
	}


	/**
	 * Absolutní normalizovaná cesta; relativní se bere od `$base`.
	 */
	public static function absolute(string $path, string $base): string
	{
		return self::normalize(self::isAbsolute($path) ? $path : $base . '/' . $path);
	}


	/**
	 * Skutečná cesta (rozpuštěné symlinky) i pro adresář, který ještě neexistuje:
	 * `realpath` nejbližšího existujícího předka + zbytek cesty.
	 */
	public static function resolve(string $path): string
	{
		$path = self::normalize($path);
		$existing = $path;
		$rest = [];
		while (!file_exists($existing) && dirname($existing) !== $existing) {
			array_unshift($rest, basename($existing));
			$existing = dirname($existing);
		}

		$real = realpath($existing);
		return self::normalize(($real === false ? $existing : $real) . '/' . implode('/', $rest));
	}


	/**
	 * Leží `$path` v `$parent` (nebo je to ono)? Obě cesty musí být normalizované.
	 */
	public static function isInside(string $path, string $parent): bool
	{
		$parent = rtrim($parent, '/');
		return $path === $parent || str_starts_with($path, $parent . '/');
	}


	/**
	 * Součet velikostí souborů v adresáři (rekurzivně, symlinky se nesledují).
	 * Vrací null, když adresář neexistuje, nejde přečíst nebo má víc než `$maxEntries` položek.
	 */
	public static function dirSize(string $dir, int $maxEntries = 500_000): ?int
	{
		if (!is_dir($dir)) {
			return null;
		}

		$total = 0;
		$count = 0;
		try {
			$iterator = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
				RecursiveIteratorIterator::LEAVES_ONLY,
				RecursiveIteratorIterator::CATCH_GET_CHILD,
			);
			foreach ($iterator as $file) {
				if (++$count > $maxEntries) {
					return null;
				}
				if ($file->isLink() || !$file->isFile()) {
					continue;
				}
				try {
					$total += $file->getSize();
				} catch (\RuntimeException) {
					// soubor zmizel mezi výpisem a čtením velikosti
				}
			}
		} catch (\UnexpectedValueException) {
			return null;
		}

		return $total;
	}
}
