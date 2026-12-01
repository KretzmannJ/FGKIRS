<?php

namespace Tests\Domain;

use Helpers\Format;
use Models\FeeSchedule;
use PHPUnit\Framework\TestCase;

final class FeeScheduleTest extends TestCase
{
    public function testParseMoneyAcceptsBrazilianAndPlainFormats(): void
    {
        $this->assertSame(1400.0, Format::parseMoney('1.400,00'));
        $this->assertSame(50.5, Format::parseMoney('50,5'));
        $this->assertSame(1400.5, Format::parseMoney('1400.50'));
        $this->assertSame(180.0, Format::parseMoney('R$ 180,00'));
    }

    public function testParseMoneyReturnsNullForBlankOrInvalid(): void
    {
        $this->assertNull(Format::parseMoney(''));
        $this->assertNull(Format::parseMoney('abc'));
    }

    public function testMoneyFormatting(): void
    {
        $this->assertSame('R$ 1.400,00', Format::money(1400.0));
        $this->assertSame('—', Format::money(null));
    }

    public function testTotalSumsOnlyExistingAmounts(): void
    {
        $this->assertSame(800.0, FeeSchedule::total(['fgkirs_amount' => '250.00', 'cbki_amount' => '550.00']));
        $this->assertSame(180.0, FeeSchedule::total(['fgkirs_amount' => null, 'cbki_amount' => '180.00']));
        $this->assertNull(FeeSchedule::total(['fgkirs_amount' => null, 'cbki_amount' => null]));
    }

    public function testParagraphsSplitsAndDropsBlankLines(): void
    {
        $this->assertSame(['a', 'b'], FeeSchedule::paragraphs("a\r\n\r\n b \n"));
        $this->assertSame([], FeeSchedule::paragraphs(null));
    }
}
