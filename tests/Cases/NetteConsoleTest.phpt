<?php

declare(strict_types=1);

use Tester\Assert;
use VitalsProbe\Tests\TestDir;

require __DIR__ . '/../bootstrap.php';


/**
 * Skutečný konzolový skript v `bin/` projektu: Nette v něm nastaví `wwwDir` na `bin/`, ne na document root.
 *
 * @param array<string, mixed> $config konfigurace rozšíření `vitals`
 */
function createConsoleScript(string $project, array $config = []): string
{
	$autoload = realpath(__DIR__ . '/../../vendor/autoload.php');
	assert(is_string($autoload));
	mkdir($project . '/bin');
	$script = $project . '/bin/console.php';
	file_put_contents($script, '<?php
require ' . var_export($autoload, true) . ';

$configurator = new Nette\Bootstrap\Configurator;
$configurator->setTempDirectory(' . var_export($project . '/temp/nette', true) . ');
$configurator->addStaticParameters(["rootDir" => ' . var_export($project, true) . ']); // jinak by to byl kořen balíčku, ve kterém test běží
$configurator->addConfig([
	"extensions" => ["vitals" => VitalsProbe\Bridges\NetteExtension::class],
	"vitals" => ' . var_export($config, true) . ',
]);
$container = $configurator->createContainer();

$command = $container->getByType(VitalsProbe\Bridges\StatusCommand::class);
$application = new Symfony\Component\Console\Application;
method_exists($application, "addCommand") ? $application->addCommand($command) : $application->add($command);
$application->setDefaultCommand($command->getName(), true);
$application->setAutoExit(false);
exit($application->run());
');
	return $script;
}


/**
 * @param list<string> $args
 * @return array{int, string, string}
 */
function runScript(string $script, array $args): array
{
	$process = proc_open(array_merge([PHP_BINARY, $script], $args), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
	assert(is_resource($process));
	$out = (string) stream_get_contents($pipes[1]);
	$err = (string) stream_get_contents($pipes[2]);
	return [proc_close($process), $out, $err];
}


test('konzole v bin/: log v <rootDir>/www se odmítne i přesto, že Nette wwwDir nastaví na bin/', function () {
	$project = TestDir::project();
	$script = createConsoleScript($project);

	[$code, $out, $err] = runScript($script, ['--log-dir=www/log']);

	Assert::same(2, $code, $out . $err);
	Assert::contains('document rootu', $out . $err);
	Assert::false(file_exists($project . '/www/log'));
});


test('konzole v bin/: běžný zápis do <rootDir>/log projde bez varování', function () {
	$project = TestDir::project();
	$script = createConsoleScript($project);

	[$code, $out, $err] = runScript($script, ['-v']);

	Assert::same(0, $code, $out . $err);
	Assert::same('', $err);
	Assert::contains("Zapsáno: $project/log/vitals-status.json", $out);
	Assert::true(is_file($project . '/log/vitals-status.json'));
});


test('konzole v bin/: bez <rootDir>/www je varování na stderr a stav se zapíše', function () {
	$project = TestDir::project();
	TestDir::remove($project . '/www');
	$script = createConsoleScript($project);

	[$code, , $err] = runScript($script, []);

	Assert::same(0, $code, $err);
	Assert::contains('Varování: document root není znám', $err);
	Assert::true(is_file($project . '/log/vitals-status.json'));
});


test('konzole v bin/: wwwDir z konfigurace se použije místo odhadu', function () {
	$project = TestDir::project();
	mkdir($project . '/public');
	$script = createConsoleScript($project, ['wwwDir' => $project . '/public']);

	[$code, $out, $err] = runScript($script, ['--log-dir=public/log']);

	Assert::same(2, $code, $out . $err);
	Assert::contains('document rootu', $out . $err);
});
