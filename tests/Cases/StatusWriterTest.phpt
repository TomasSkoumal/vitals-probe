<?php

declare(strict_types=1);

use Tester\Assert;
use VitalsProbe\Config;
use VitalsProbe\Probe;
use VitalsProbe\ProbeException;
use VitalsProbe\StatusWriter;
use VitalsProbe\Tests\TestDir;

require __DIR__ . '/../bootstrap.php';


function writeStatus(Config $config): string
{
	return StatusWriter::write($config, (new Probe($config))->collect());
}


test('zapíše platný JSON, žádný .tmp nezůstane, vznikne .htaccess', function () {
	$project = TestDir::project();

	$path = writeStatus(Config::fromOptions($project));

	Assert::same($project . '/log/vitals-status.json', $path);
	$data = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
	Assert::same(1, $data['schema']);
	Assert::same(0644, fileperms($path) & 0777);
	Assert::same([], glob($project . '/log/*.tmp'));
	Assert::contains('Require all denied', (string) file_get_contents($project . '/log/.htaccess'));
});


test('existující .htaccess se nepřepíše, ani když je prázdný', function () {
	$project = TestDir::project();
	file_put_contents($project . '/log/.htaccess', "# moje pravidla\n");

	writeStatus(Config::fromOptions($project));

	Assert::same("# moje pravidla\n", file_get_contents($project . '/log/.htaccess'));
});


test('--no-htaccess .htaccess nevytvoří', function () {
	$project = TestDir::project();

	writeStatus(Config::fromOptions($project, ['htaccess' => false]));

	Assert::false(file_exists($project . '/log/.htaccess'));
});


test('opakovaný zápis přepíše soubor', function () {
	$project = TestDir::project();
	$config = Config::fromOptions($project);

	writeStatus($config);
	file_put_contents($project . '/log/vitals-status.json', 'stará data');
	writeStatus($config);

	Assert::same(1, json_decode((string) file_get_contents($project . '/log/vitals-status.json'), true)['schema']);
});


test('neexistující log adresář se vytvoří (i vnořený)', function () {
	$project = TestDir::project();

	$path = writeStatus(Config::fromOptions($project, ['log-dir' => 'private/log']));

	Assert::same($project . '/private/log/vitals-status.json', $path);
	Assert::true(is_file($path));
});


test('log adresář v document rootu se odmítne a nic se nezapíše', function () {
	$project = TestDir::project();

	foreach (['www', 'www/log', 'www/neexistuje/log'] as $log) {
		$config = Config::fromOptions($project, ['log-dir' => $log, 'www-dir' => 'www']);
		$e = Assert::exception(fn() => writeStatus($config), ProbeException::class, '%a%document rootu%a%');
		Assert::same(ProbeException::Refused, $e->getCode());
	}

	Assert::same([], glob($project . '/www/*'));
	Assert::false(file_exists($project . '/www/.htaccess'));
});


test('document root: sourozenec se stejným prefixem je v pořádku', function () {
	$project = TestDir::project();
	mkdir($project . '/www2');

	$path = writeStatus(Config::fromOptions($project, ['log-dir' => 'www2', 'www-dir' => 'www']));

	Assert::same($project . '/www2/vitals-status.json', $path);
});


test('document root: symlink do webu se rozpozná', function () {
	$project = TestDir::project();
	symlink($project . '/www', $project . '/odkaz');

	Assert::exception(
		fn() => writeStatus(Config::fromOptions($project, ['log-dir' => 'odkaz/log', 'www-dir' => 'www'])),
		ProbeException::class,
		'%a%document rootu%a%',
	);
	Assert::false(file_exists($project . '/www/log'));
});


test('document root: ../ v cestě nepomůže', function () {
	$project = TestDir::project();

	Assert::exception(
		fn() => writeStatus(Config::fromOptions($project, ['log-dir' => 'log/../www/x', 'www-dir' => 'www'])),
		ProbeException::class,
		'%a%document rootu%a%',
	);
});


test('log adresář, který je soubor, skončí chybou', function () {
	$project = TestDir::project();
	file_put_contents($project . '/soubor', 'x');

	Assert::exception(
		fn() => writeStatus(Config::fromOptions($project, ['log-dir' => 'soubor'])),
		ProbeException::class,
	);
});
