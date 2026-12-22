<?php

declare(strict_types=1);

namespace VitalsProbe\Bridges;

use Nette\DI\CompilerExtension;
use Nette\Schema\Expect;
use Nette\Schema\Schema;


/**
 * Registrace příkazu `vitals:status` v Nette DI (pro contributte/console):
 *
 *     extensions:
 *         vitals: VitalsProbe\Bridges\NetteExtension
 *
 *     vitals:
 *         logDir: %appDir%/../private/log   # nepovinné, výchozí %rootDir%/log
 *
 * Výchozí cesty se berou z parametrů Nette (rootDir, tempDir, vendorDir). Parametr `wwwDir` se **nepoužívá**: Nette ho
 * v konzoli nastaví na adresář spouštěného skriptu (typicky `bin/`), takže by kontrola document rootu nic nekontrolovala.
 * Document root je `wwwDir` z konfigurace rozšíření, jinak `<rootDir>/www`, když existuje, jinak se vypíše varování.
 * Je to volitelný můstek:
 * třída se načte jen když ji konfigurace uvede, balíček na Nette ani Symfony nezávisí.
 */
final class NetteExtension extends CompilerExtension
{
	public function getConfigSchema(): Schema
	{
		return Expect::structure([
			'projectDir' => Expect::string()->nullable(),
			'logDir' => Expect::string()->nullable(),
			'tempDir' => Expect::string()->nullable(),
			'wwwDir' => Expect::string()->nullable(),
			'vendorDir' => Expect::string()->nullable(),
			'revisionFile' => Expect::string()->nullable(),
		]);
	}


	public function loadConfiguration(): void
	{
		/** @var object{projectDir: ?string, logDir: ?string, tempDir: ?string, wwwDir: ?string, vendorDir: ?string, revisionFile: ?string} $config */
		$config = $this->config;
		$params = $this->getContainerBuilder()->parameters;

		$projectDir = $config->projectDir ?? $params['rootDir'] ?? (isset($params['appDir']) ? dirname($params['appDir']) : getcwd());

		$defaults = [
			'log-dir' => $config->logDir,
			'temp-dir' => $config->tempDir ?? $params['tempDir'] ?? null,
			'www-dir' => $config->wwwDir,
			'vendor-dir' => $config->vendorDir ?? $params['vendorDir'] ?? null,
			'revision-file' => $config->revisionFile,
		];

		$this->getContainerBuilder()
			->addDefinition($this->prefix('command'))
			->setFactory(StatusCommand::class, [$projectDir, array_filter($defaults, 'is_string'), true])
			->addTag('console.command', StatusCommand::Name);
	}
}
