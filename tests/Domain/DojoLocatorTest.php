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

    public function testDirectionsNeedAStreetAddress(): void
    {
        $this->assertNull(DojoLocator::directionsUrl('', 'Alegrete', 'RS'));
        $this->assertNull(DojoLocator::directionsUrl('xxxxxx', 'Santa Rosa', 'RS'));
        $this->assertStringEndsWith(
            'destination=Barros%20cassal%2C%20Alegrete%2C%20RS',
            DojoLocator::directionsUrl(' Barros cassal ', 'Alegrete', 'RS')
        );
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
