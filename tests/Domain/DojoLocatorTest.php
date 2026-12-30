<?php

namespace Tests\Domain;

use Helpers\DojoLocator;
use PHPUnit\Framework\TestCase;

class DojoLocatorTest extends TestCase
{
    public function testMatchesCityIgnoringCaseAccentsAndSpaces(): void
    {
        $this->assertSame(DojoLocator::locate('Viamão', 'RS'), DojoLocator::locate('VIAMAO ', 'rs'));
        $this->assertNotNull(DojoLocator::locate('Cândido Godói', 'RS'));
    }

    public function testMatchesNamesSpelledWithoutTheApostrophe(): void
    {
        $this->assertNotNull(DojoLocator::locate('SANTANA DO LIVRAMENTO', 'RS'));
        $this->assertSame(DojoLocator::locate("Sant'Ana do Livramento", 'RS'), DojoLocator::locate('Santana do Livramento', 'RS'));
    }

    public function testStateSuffixInCityNameWins(): void
    {
        $this->assertSame(
            DojoLocator::locate('Águas de Chapecó', 'SC'),
            DojoLocator::locate('ÁGUAS DE CHAPECÓ SC', 'RS')
        );
        $this->assertNotNull(DojoLocator::locate('Cachoeirinha-RS ', 'RS'));
    }

    public function testUnknownCityIsNotPlaced(): void
    {
        $this->assertNull(DojoLocator::locate('FGKIRS - RS', 'RS'));
        $this->assertNull(DojoLocator::locate('', null));
    }
}
