<?php

declare(strict_types=1);

namespace VitalsProbe\Bridges;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use VitalsProbe\Config;
use VitalsProbe\Probe;
use VitalsProbe\ProbeException;
use VitalsProbe\StatusWriter;


/**
 * Příkaz `vitals:status` pro Symfony konzoli (contributte/console, symfony/console).
 * Zapisuje totéž co `vendor/bin/vitals-status`.
 */
final class StatusCommand extends Command
{
	public const Name = 'vitals:status';


	/**
	 * @param array<string, string|null> $defaults výchozí cesty (klíče z {@see Config::PathOptions}), volby příkazu je přebijí
	 * @param bool $guessWwwDir bez `www-dir` použít `<projekt>/www`, když existuje, jinak vypsat varování (kontrola log adresáře by se přeskočila)
	 */
	public function __construct(
		private readonly string $projectDir,
		private readonly array $defaults = [],
		private readonly bool $guessWwwDir = false,
	) {
		parent::__construct(self::Name);
	}


	protected function configure(): void
	{
		$this->setDescription('Zapíše stav aplikace do <log-dir>/vitals-status.json');
		foreach (Config::PathOptions as $name) {
			$this->addOption($name, null, InputOption::VALUE_REQUIRED, "Cesta ($name), relativní od adresáře projektu");
		}
		$this->addOption('no-htaccess', null, InputOption::VALUE_NONE, 'Nevytvářet log/.htaccess');
		$this->addOption('stdout', null, InputOption::VALUE_NONE, 'Vypsat JSON, nic nezapisovat');
	}


	protected function execute(InputInterface $input, OutputInterface $output): int
	{
		$options = $this->defaults;
		foreach (Config::PathOptions as $name) {
			$value = $input->getOption($name);
			if (is_string($value) && $value !== '') {
				$options[$name] = $value;
			}
		}
		$options['htaccess'] = $input->getOption('no-htaccess') !== true;

		if ($this->guessWwwDir && ($options['www-dir'] ?? '') === '') {
			if (is_dir($this->projectDir . '/www')) {
				$options['www-dir'] = 'www';
			} else {
				$this->warn($output, 'document root není znám (v konzoli ukazuje wwwDir na adresář skriptu a <projekt>/www neexistuje),'
					. ' proto se neověří, že log adresář není veřejný. Nastav v konfiguraci vitals: wwwDir nebo zadej --www-dir.');
			}
		}

		try {
			$config = Config::fromOptions($this->projectDir, $options);
			$status = (new Probe($config))->collect();

			if ($input->getOption('stdout') === true) {
				$output->write(StatusWriter::encode($status), false, OutputInterface::OUTPUT_RAW);
				return Command::SUCCESS;
			}

			$path = StatusWriter::write($config, $status);
			$output->writeln("Zapsáno: $path", OutputInterface::VERBOSITY_VERBOSE);
			return Command::SUCCESS;
		} catch (ProbeException $e) {
			$output->writeln('<error>' . OutputFormatter::escape($e->getMessage()) . '</error>');
			return $e->getCode() === ProbeException::Refused ? 2 : Command::FAILURE;
		}
	}


	private function warn(OutputInterface $output, string $message): void
	{
		$target = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
		$target->writeln('<comment>Varování: ' . OutputFormatter::escape($message) . '</comment>');
	}
}
