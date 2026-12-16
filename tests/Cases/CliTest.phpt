<?php

declare(strict_types=1);

use Tester\Assert;
use VitalsProbe\Cli;
use VitalsProbe\Tests\TestDir;

require __DIR__ . '/../bootstrap.php';


/**
 * @param list<string> $args
 * @return array{int, string, string} [kód, stdout, stderr]
 */
function runCli(array $args, string $vendorDir): array
{
	$out = fopen('php://memory', 'w+');
	$err = fopen('php://memory', 'w+');
	assert($out !== false && $err !== false);
	$code = Cli::run(['vitals-status', ...$args], $vendorDir, $out, $err);
	rewind($out);
	rewind($err);
	return [$code, (string) stream_get_contents($out), (string) stream_get_contents($err)];
}


test('nápověda a verze', function () {
	$project = TestDir::project();

	[$code, $out] = runCli(['--help'], $project . '/vendor');
	Assert::same(0, $code);
	Assert::contains('--log-dir', $out);

	[$code, $out] = runCli(['--version'], $project . '/vendor');
	Assert::same(0, $code);
	Assert::match('vitals-probe/%S%', $out);
});


test('výchozí běh zapíše log/vitals-status.json a mlčí', function () {
	$project = TestDir::project();

	[$code, $out, $err] = runCli([], $project . '/vendor');

	Assert::same(0, $code);
	Assert::same('', $out);
	Assert::same('', $err);
	Assert::true(is_file($project . '/log/vitals-status.json'));
});


test('--verbose vypíše cestu, --log-dir je relativní od projektu', function () {
	$project = TestDir::project();

	[$code, $out] = runCli(['-v', '--log-dir=private/log'], $project . '/vendor');

	Assert::same(0, $code);
	Assert::same("Zapsáno: $project/private/log/vitals-status.json\n", $out);
});


test('hodnota volby může být jako další argument', function () {
	$project = TestDir::project();

	[$code] = runCli(['--log-dir', 'jinam'], $project . '/vendor');

	Assert::same(0, $code);
	Assert::true(is_file($project . '/jinam/vitals-status.json'));
});


test('--stdout nic nezapisuje a vypíše JSON', function () {
	$project = TestDir::project();

	[$code, $out] = runCli(['--stdout'], $project . '/vendor');

	Assert::same(0, $code);
	Assert::same(1, json_decode($out, true, 512, JSON_THROW_ON_ERROR)['schema']);
	Assert::false(file_exists($project . '/log/vitals-status.json'));
	Assert::false(file_exists($project . '/log/.htaccess'));
});


test('--project-dir a výchozí vendor', function () {
	$project = TestDir::project();
	$other = TestDir::create();

	[$code, $out] = runCli(['--stdout', "--project-dir=$project"], $other . '/vendor');

	Assert::same(0, $code);
	Assert::count(3, json_decode($out, true)['composer']['packages']);
});


test('chybné volby končí kódem 2 a nápovědou na stderr', function () {
	$project = TestDir::project();

	foreach ([['--nesmysl'], ['argument'], ['--log-dir'], ['--stdout=1']] as $args) {
		[$code, $out, $err] = runCli($args, $project . '/vendor');
		Assert::same(2, $code);
		Assert::same('', $out);
		Assert::contains('Použití', $err);
	}
});


test('log v document rootu: kód 2, nic se nezapíše', function () {
	$project = TestDir::project();

	[$code, , $err] = runCli(['--log-dir=www/log', '--www-dir=www'], $project . '/vendor');

	Assert::same(2, $code);
	Assert::contains('document rootu', $err);
	Assert::false(file_exists($project . '/www/log'));
});


test('neexistující projekt: kód 1', function () {
	[$code, , $err] = runCli(['--project-dir=/neexistuje/vubec'], TestDir::create() . '/vendor');

	Assert::same(1, $code);
	Assert::contains('neexistuje', $err);
});
