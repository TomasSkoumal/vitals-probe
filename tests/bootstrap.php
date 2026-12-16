<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

Tester\Environment::setup();
date_default_timezone_set('UTC');

if (!function_exists('test')) {
	function test(string $title, Closure $fn): void
	{
		$fn();
	}
}
