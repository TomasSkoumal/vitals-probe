<?php

declare(strict_types=1);

namespace VitalsProbe\Tests;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;


/**
 * Dočasný adresář pro jeden test, po skončení skriptu se smaže.
 */
final class TestDir
{
	public static function create(): string
	{
		$dir = sys_get_temp_dir() . '/vitals-probe-test-' . bin2hex(random_bytes(6));
		mkdir($dir, 0777, true);
		$dir = (string) realpath($dir);
		register_shutdown_function(static fn() => self::remove($dir));
		return $dir;
	}


	/**
	 * Projekt jako na hostingu: vendor/composer/installed.json, log s pár soubory, temp, REVISION.
	 */
	public static function project(): string
	{
		$dir = self::create();
		mkdir($dir . '/vendor/composer', 0777, true);
		mkdir($dir . '/log', 0777, true);
		mkdir($dir . '/temp/cache', 0777, true);
		mkdir($dir . '/www', 0777, true);
		file_put_contents($dir . '/vendor/composer/installed.json', json_encode([
			'packages' => [
				['name' => 'nette/utils', 'version' => 'v4.0.5', 'source' => ['reference' => 'aaa111'], 'dist' => ['reference' => 'bbb222']],
				['name' => 'latte/latte', 'version' => 'v3.0.20', 'dist' => ['reference' => 'ccc333']],
				['name' => 'foo/bar', 'version' => '1.0.0'],
			],
			'dev' => false,
			'dev-package-names' => [],
		]));
		file_put_contents($dir . '/log/exception.log', str_repeat('x', 1000));
		file_put_contents($dir . '/temp/cache/a', str_repeat('y', 300));
		file_put_contents($dir . '/temp/b', str_repeat('z', 24));
		return $dir;
	}


	public static function remove(string $dir): void
	{
		if (!is_dir($dir) || is_link($dir)) {
			@unlink($dir);
			return;
		}
		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
			RecursiveIteratorIterator::CHILD_FIRST,
		);
		foreach ($iterator as $file) {
			$file->isDir() && !$file->isLink() ? @rmdir($file->getPathname()) : @unlink($file->getPathname());
		}
		@rmdir($dir);
	}
}
