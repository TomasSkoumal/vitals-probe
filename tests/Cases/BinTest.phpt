<?php

declare(strict_types=1);

use Tester\Assert;
use VitalsProbe\Tests\TestDir;

require __DIR__ . '/../bootstrap.php';


/**
 * @param list<string> $args
 * @return array{int, string, string}
 */
function runBin(array $args, string $script): array
{
	$cmd = array_merge([PHP_BINARY, $script], $args);
	$process = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
	assert(is_resource($process));
	$out = (string) stream_get_contents($pipes[1]);
	$err = (string) stream_get_contents($pipes[2]);
	return [proc_close($process), $out, $err];
}


test('bin/vitals-status zapíše stav do zadaného projektu', function () {
	$project = TestDir::project();

	[$code, $out, $err] = runBin(["--project-dir=$project", '-v'], __DIR__ . '/../../bin/vitals-status');

	Assert::same(0, $code, $err);
	Assert::same("Zapsáno: $project/log/vitals-status.json\n", $out);
	Assert::same(1, json_decode((string) file_get_contents($project . '/log/vitals-status.json'), true)['schema']);
});


test('bin/vitals-status přes symlink (jako vendor/bin)', function () {
	$project = TestDir::project();
	$link = $project . '/vendor-bin-link';
	symlink(realpath(__DIR__ . '/../../bin/vitals-status') ?: '', $link);

	[$code, , $err] = runBin(["--project-dir=$project"], $link);

	Assert::same(0, $code, $err);
	Assert::true(is_file($project . '/log/vitals-status.json'));
});


test('bin/vitals-status: odmítnutý log má kód 2', function () {
	$project = TestDir::project();

	[$code, , $err] = runBin(["--project-dir=$project", '--log-dir=www', '--www-dir=www'], __DIR__ . '/../../bin/vitals-status');

	Assert::same(2, $code);
	Assert::contains('document rootu', $err);
});


test('bin/vitals-status přes proxy z vendor/bin (Composer 2.2+ posílá _composer_autoload_path s ../)', function () {
	$project = TestDir::project();
	$packageBin = realpath(__DIR__ . '/../../bin/vitals-status');
	$autoload = realpath(__DIR__ . '/../../vendor/autoload.php');
	assert(is_string($packageBin) && is_string($autoload));

	// vendor/autoload.php projektu předáme dál na autoloader tohoto repa
	file_put_contents($project . '/vendor/autoload.php', "<?php\nrequire " . var_export($autoload, true) . ";\n");
	mkdir($project . '/vendor/bin');
	file_put_contents(
		$project . '/vendor/bin/vitals-status',
		"#!/usr/bin/env php\n<?php\n\$GLOBALS['_composer_autoload_path'] = __DIR__ . '/..' . '/autoload.php';\nreturn include " . var_export($packageBin, true) . ";\n",
	);

	[$code, $out, $err] = runBin(['-v'], $project . '/vendor/bin/vitals-status');

	Assert::same(0, $code, $err);
	Assert::same("Zapsáno: $project/log/vitals-status.json\n", $out);
});
