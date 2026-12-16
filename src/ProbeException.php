<?php

declare(strict_types=1);

namespace VitalsProbe;


/**
 * Chyba, kterou jde uživateli srozumitelně vypsat (špatná cesta, log adresář pod document rootem, zápis se nepovedl).
 */
final class ProbeException extends \RuntimeException
{
	/** kód výjimky: log adresář je veřejný, zápis se z bezpečnostních důvodů odmítl */
	public const Refused = 2;
}
