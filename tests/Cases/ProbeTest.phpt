<?php

declare(strict_types=1);

use Tester\Assert;
use VitalsProbe\Config;
use VitalsProbe\Probe;
use VitalsProbe\Tests\TestDir;

require __DIR__ . '/../bootstrap.php';


test('struktura schema 1', function () {
	$project = TestDir::project();
	file_put_contents($project . '/REVISION', "1a2b3c4\n");

	$data = (new Probe(Config::fromOptions($project)))->collect(new DateTimeImmutable('2026-12-16 10:00:00', new DateTimeZone('Europe/Prague')));

	Assert::same(1, $data['schema']);
	Assert::same('2026-12-16T10:00:00+01:00', $data['generated_at']);
	Assert::match('vitals-probe/%S%', $data['probe']);
	Assert::same(PHP_VERSION, $data['php']['version']);
	Assert::same(PHP_SAPI, $data['php']['sapi']);
	Assert::true(in_array('json', $data['php']['extensions'], true));
	Assert::same($data['php']['extensions'], array_values(array_unique($data['php']['extensions'])));
	Assert::same(['memory_limit', 'max_execution_time', 'upload_max_filesize', 'post_max_size', 'opcache.enable'], array_keys($data['php']['ini']));
	Assert::same(ini_get('memory_limit'), $data['php']['ini']['memory_limit']);
	Assert::same(['revision' => '1a2b3c4', 'revision_source' => 'REVISION'], $data['app']);
	Assert::same(['log_bytes' => 1000, 'temp_bytes' => 324], $data['sizes']);
});


test('composer: balíčky seřazené, reference ze source nebo dist, dev příznak, mtime', function () {
	$project = TestDir::project();
	touch($project . '/vendor/composer/installed.json', (int) strtotime('2026-12-10T14:02:11+00:00'));

	$composer = (new Probe(Config::fromOptions($project)))->collect()['composer'];

	Assert::same('2026-12-10T14:02:11+00:00', $composer['installed_mtime']);
	Assert::false($composer['dev']);
	Assert::same([
		['name' => 'foo/bar', 'version' => '1.0.0', 'reference' => null],
		['name' => 'latte/latte', 'version' => 'v3.0.20', 'reference' => 'ccc333'],
		['name' => 'nette/utils', 'version' => 'v4.0.5', 'reference' => 'aaa111'],
	], $composer['packages']);
});


test('composer 1: installed.json je rovnou seznam', function () {
	$project = TestDir::project();
	file_put_contents($project . '/vendor/composer/installed.json', json_encode([
		['name' => 'a/b', 'version' => '2.0.0', 'source' => ['reference' => 'abc']],
	]));

	$composer = (new Probe(Config::fromOptions($project)))->collect()['composer'];

	Assert::null($composer['dev']);
	Assert::same([['name' => 'a/b', 'version' => '2.0.0', 'reference' => 'abc']], $composer['packages']);
});


test('chybějící nebo rozbitý installed.json nespadne', function () {
	$project = TestDir::project();
	file_put_contents($project . '/vendor/composer/installed.json', '{rozbité');
	$composer = (new Probe(Config::fromOptions($project)))->collect()['composer'];
	Assert::same([], $composer['packages']);
	Assert::notNull($composer['installed_mtime']);

	unlink($project . '/vendor/composer/installed.json');
	$composer = (new Probe(Config::fromOptions($project)))->collect()['composer'];
	Assert::same(['installed_mtime' => null, 'dev' => null, 'packages' => []], $composer);
});


test('revize: neplatný REVISION se ignoruje, pak .git', function () {
	$project = TestDir::project();
	file_put_contents($project . '/REVISION', "heslo=tajne věci a mezery\n");
	Assert::same(['revision' => null, 'revision_source' => null], (new Probe(Config::fromOptions($project)))->collect()['app']);

	$hash = str_repeat('ab', 20);
	mkdir($project . '/.git/refs/heads', 0777, true);
	file_put_contents($project . '/.git/HEAD', "ref: refs/heads/main\n");
	file_put_contents($project . '/.git/refs/heads/main', $hash . "\n");
	Assert::same(['revision' => 'abababa', 'revision_source' => 'git'], (new Probe(Config::fromOptions($project)))->collect()['app']);

	// packed-refs
	unlink($project . '/.git/refs/heads/main');
	file_put_contents($project . '/.git/packed-refs', "# pack-refs\n" . str_repeat('cd', 20) . " refs/heads/main\n");
	Assert::same('cdcdcdc', (new Probe(Config::fromOptions($project)))->collect()['app']['revision']);

	// detached HEAD
	file_put_contents($project . '/.git/HEAD', str_repeat('ef', 20) . "\n");
	Assert::same('efefefe', (new Probe(Config::fromOptions($project)))->collect()['app']['revision']);
});


test('revize: vlastní soubor', function () {
	$project = TestDir::project();
	file_put_contents($project . '/deploy.txt', "v1.2.3\n");
	$app = (new Probe(Config::fromOptions($project, ['revision-file' => 'deploy.txt'])))->collect()['app'];
	Assert::same(['revision' => 'v1.2.3', 'revision_source' => 'deploy.txt'], $app);
});


test('žádné tajemství z prostředí ani konfigurace ve výstupu', function () {
	$project = TestDir::project();
	putenv('VITALS_TEST_SECRET=hunter2-tajne');
	$_SERVER['VITALS_TEST_SECRET'] = 'hunter2-tajne';
	$_ENV['DB_PASSWORD'] = 'hunter2-tajne';
	file_put_contents($project . '/.env', 'DB_PASSWORD=hunter2-tajne');

	$json = json_encode((new Probe(Config::fromOptions($project)))->collect(), JSON_THROW_ON_ERROR);

	Assert::false(str_contains($json, 'hunter2'));
	Assert::false(str_contains($json, $project), 'výstup neobsahuje cesty');
	Assert::same(
		['schema', 'generated_at', 'probe', 'php', 'composer', 'app', 'sizes'],
		array_keys(json_decode($json, true)),
	);
});


test('velikosti: neexistující adresář je null, symlinky se nesledují', function () {
	$project = TestDir::project();
	$outside = TestDir::create();
	file_put_contents($outside . '/big', str_repeat('q', 5000));
	symlink($outside, $project . '/temp/link');

	$sizes = (new Probe(Config::fromOptions($project, ['log-dir' => 'neni'])))->collect()['sizes'];

	Assert::null($sizes['log_bytes']);
	Assert::same(324, $sizes['temp_bytes']);
});
