<?php

declare(strict_types=1);

use Nette\Bootstrap\Configurator;
use Symfony\Component\Console\Tester\CommandTester;
use Tester\Assert;
use VitalsProbe\Bridges\NetteExtension;
use VitalsProbe\Bridges\StatusCommand;
use VitalsProbe\Tests\TestDir;

require __DIR__ . '/../bootstrap.php';


function createContainer(string $project, array $config = []): Nette\DI\Container
{
	$configurator = new Configurator;
	$configurator->setTempDirectory(TestDir::create());
	$configurator->addStaticParameters([
		'appDir' => $project . '/app',
		'wwwDir' => $project . '/www',
		'rootDir' => $project,
		'vendorDir' => $project . '/vendor',
	]);
	$configurator->addConfig([
		'extensions' => ['vitals' => NetteExtension::class],
		'vitals' => $config,
	]);
	return $configurator->createContainer();
}


test('Symfony příkaz bez Nette: zapíše stav, -v vypíše cestu', function () {
	$project = TestDir::project();
	$tester = new CommandTester(new StatusCommand($project));

	$code = $tester->execute([], ['verbosity' => Symfony\Component\Console\Output\OutputInterface::VERBOSITY_VERBOSE]);

	Assert::same(0, $code);
	Assert::contains("Zapsáno: $project/log/vitals-status.json", $tester->getDisplay());
	Assert::true(is_file($project . '/log/vitals-status.json'));
});


test('Symfony příkaz: --stdout a volby přebíjejí výchozí hodnoty', function () {
	$project = TestDir::project();
	$tester = new CommandTester(new StatusCommand($project, ['log-dir' => 'vychozi']));

	Assert::same(0, $tester->execute(['--stdout' => true]));
	Assert::same(1, json_decode($tester->getDisplay(), true)['schema']);
	Assert::false(file_exists($project . '/vychozi'));

	Assert::same(0, $tester->execute([]));
	Assert::true(is_file($project . '/vychozi/vitals-status.json'));

	Assert::same(0, $tester->execute(['--log-dir' => 'jine']));
	Assert::true(is_file($project . '/jine/vitals-status.json'));
});


test('Symfony příkaz: log v document rootu skončí kódem 2', function () {
	$project = TestDir::project();
	$tester = new CommandTester(new StatusCommand($project, ['www-dir' => 'www']));

	Assert::same(2, $tester->execute(['--log-dir' => 'www/log']));
	Assert::contains('document rootu', $tester->getDisplay());
	Assert::false(file_exists($project . '/www/log'));
});


test('Nette rozšíření: výchozí cesty z parametrů, příkaz má tag console.command', function () {
	$project = TestDir::project();
	$container = createContainer($project);

	$command = $container->getByType(StatusCommand::class);
	Assert::same('vitals:status', $command->getName());
	Assert::same(['vitals.command' => 'vitals:status'], $container->findByTag('console.command'));

	// www-dir se bere z parametru wwwDir, takže log v něm se odmítne
	$tester = new CommandTester($command);
	Assert::same(2, $tester->execute(['--log-dir' => 'www']));

	Assert::same(0, $tester->execute([]));
	Assert::true(is_file($project . '/log/vitals-status.json'));
});


test('Nette rozšíření: logDir z konfigurace', function () {
	$project = TestDir::project();
	$container = createContainer($project, ['logDir' => $project . '/app/../private/log']);

	Assert::same(0, (new CommandTester($container->getByType(StatusCommand::class)))->execute([]));

	Assert::true(is_file($project . '/private/log/vitals-status.json'));
});
