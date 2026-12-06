<?php

namespace Tests\Domain;

use Domain\Finance\BeltClass;
use Domain\Finance\ChargeCategory;
use Domain\Finance\ChargeRules;
use Domain\Finance\ChargeStatus;
use Domain\Finance\PaymentStatus;
use Domain\Finance\PixPayload;
use PHPUnit\Framework\TestCase;

final class FinanceTest extends TestCase
{
    // ------------------------------------------------------------------ Pix

    public function testCrcMatchesTheBacenManualExample(): void
    {
        $payload = '00020126580014br.gov.bcb.pix0136123e4567-e12b-12d1-a456-4266554400005204000053039865802BR'
            . '5913Fulano de Tal6008BRASILIA62070503***6304';

        $this->assertSame('1D3D', PixPayload::crc16($payload));
    }

    public function testStaticPayloadWithAmountForCnpjKey(): void
    {
        $payload = PixPayload::build('29.834.577/0001-80', 'cnpj', 'FGKIRS', 'Santa Rosa', 150.0);

        $this->assertStringStartsWith('000201', $payload);
        $this->assertStringContainsString('0014br.gov.bcb.pix011429834577000180', $payload);
        $this->assertStringContainsString('5406150.00', $payload);
        $this->assertStringContainsString('5802BR5906FGKIRS6010SANTA ROSA', $payload);
        $this->assertStringContainsString('62070503***', $payload);
        $this->assertSame(PixPayload::crc16(substr($payload, 0, -4)), substr($payload, -4));
    }

    public function testPayloadWithoutAmountOmitsField54(): void
    {
        $payload = PixPayload::build('29834577000180', 'cnpj', 'FGKIRS', 'Santa Rosa');

        $this->assertStringNotContainsString('5406', $payload);
        $this->assertStringContainsString('53039865802BR', $payload);
    }

    public function testNameAndCityAreTransliteratedAndTruncated(): void
    {
        $payload = PixPayload::build('29834577000180', 'cnpj', 'Federação Gaúcha de Karatê Interestilos', 'São José dos Pinhais', 1.0);

        $this->assertStringContainsString('5925FEDERACAO GAUCHA DE KARA', $payload);
        $this->assertStringContainsString('6015SAO JOSE DOS PI', $payload);
    }

    public function testKeyNormalization(): void
    {
        $this->assertSame('29834577000180', PixPayload::normalizeKey('29.834.577/0001-80', 'cnpj'));
        $this->assertSame('+5551999998888', PixPayload::normalizeKey('(51) 99999-8888', 'phone'));
        $this->assertSame('pix@fgkirs.com.br', PixPayload::normalizeKey('PIX@fgkirs.com.br', 'email'));
        $this->assertSame('29.834.577/0001-80', PixPayload::displayKey('29834577000180', 'cnpj'));
    }

    public function testInvalidKeyIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        PixPayload::normalizeKey('123', 'cnpj');
    }

    // ------------------------------------------------------------------ pricing rules

    public function testCertificateCodePrecedence(): void
    {
        $this->assertSame(ChargeRules::CERTIFICATE, ChargeRules::certificateCode(false));
        $this->assertSame(ChargeRules::CERTIFICATE_COPY, ChargeRules::certificateCode(true));
    }

    public function testResolveFallsBackToThePlainCertificatePrice(): void
    {
        $plain = ['id' => 12, 'label' => 'Certificados KYU', 'fgkirs_amount' => '50.00', 'cbki_amount' => null];
        $bound = [ChargeRules::CERTIFICATE => $plain];

        $resolved = ChargeRules::resolve(ChargeRules::CERTIFICATE_COPY, $bound);

        $this->assertSame(ChargeRules::CERTIFICATE, $resolved['code']);
        $this->assertSame(12, $resolved['item']['id']);
    }

    public function testResolvePrefersTheSpecificItem(): void
    {
        $bound = [
            ChargeRules::CERTIFICATE      => ['id' => 12, 'fgkirs_amount' => '50.00', 'cbki_amount' => null],
            ChargeRules::CERTIFICATE_COPY => ['id' => 14, 'fgkirs_amount' => '30.00', 'cbki_amount' => null],
        ];

        $this->assertSame(14, ChargeRules::resolve(ChargeRules::CERTIFICATE_COPY, $bound)['item']['id']);
    }

    public function testResolveReturnsNullWhenNothingIsBound(): void
    {
        $this->assertNull(ChargeRules::resolve(ChargeRules::CERTIFICATE_COPY, []));
    }

    public function testAmountsSplitFederationAndConfederation(): void
    {
        $this->assertSame(
            ['fgkirs' => 250.0, 'cbki' => 550.0, 'total' => 800.0],
            ChargeRules::amounts(['fgkirs_amount' => '250.00', 'cbki_amount' => '550.00'])
        );
        $this->assertSame(
            ['fgkirs' => 50.0, 'cbki' => 0.0, 'total' => 50.0],
            ChargeRules::amounts(['fgkirs_amount' => '50.00', 'cbki_amount' => null])
        );
    }

    public function testSumHasNoFloatDrift(): void
    {
        $this->assertSame(0.3, ChargeRules::sum(['0.10', '0.20']));
        $this->assertSame(2500.0, ChargeRules::sum(array_fill(0, 50, '50.00')));
    }

    public function testCodesBelongToTheirTabs(): void
    {
        $this->assertSame(ChargeCategory::CERTIFICATE, ChargeRules::category(ChargeRules::CERTIFICATE));
        $this->assertSame(ChargeCategory::CERTIFICATE, ChargeRules::category(ChargeRules::CERTIFICATE_COPY));
        $this->assertSame(ChargeCategory::ANNUAL_FEE, ChargeRules::category(ChargeRules::ANNUAL_BLACK));
        $this->assertSame(ChargeCategory::ANNUAL_FEE, ChargeRules::category(ChargeRules::ANNUAL_BROWN));
    }

    public function testAnnualFeeDoesNotFallBackToTheCertificatePrice(): void
    {
        $bound = [ChargeRules::CERTIFICATE => ['id' => 12, 'fgkirs_amount' => '50.00', 'cbki_amount' => null]];

        $this->assertNull(ChargeRules::resolve(ChargeRules::ANNUAL_BLACK, $bound));
    }

    public function testAnnualCodePerBeltClass(): void
    {
        $this->assertSame(ChargeRules::ANNUAL_BLACK, ChargeRules::annualCode(BeltClass::BLACK));
        $this->assertSame(ChargeRules::ANNUAL_BROWN, ChargeRules::annualCode(BeltClass::BROWN));
        $this->assertNull(ChargeRules::annualCode(null));
    }

    // ------------------------------------------------------------------ belt class

    public function testBlackBeltIsDetectedByNameEvenWithoutTheFlag(): void
    {
        $this->assertSame(BeltClass::BLACK, BeltClass::of('Faixa preta', '#000000', false));
        $this->assertSame(BeltClass::BLACK, BeltClass::of('2º DAN', '#000000'));
        $this->assertSame(BeltClass::BLACK, BeltClass::of('qualquer', null, true));
    }

    public function testBrownBeltIsDetectedByColorOrName(): void
    {
        $this->assertSame(BeltClass::BROWN, BeltClass::of('1º kyu', '#804a00'));
        $this->assertSame(BeltClass::BROWN, BeltClass::of('Faixa marrom', null));
    }

    public function testColoredBeltsPayNoAnnualFee(): void
    {
        foreach (['#ff7b00', '#ff0f0f', '#fbff00', '#24a800', '#0084ff', '#a100a9', '#ffffff'] as $color) {
            $this->assertNull(BeltClass::of('5º kyu', $color), $color);
        }
        $this->assertNull(BeltClass::of('5º kyu', null));
    }

    // ------------------------------------------------------------------ statuses

    public function testChargeLifecycle(): void
    {
        $this->assertTrue(ChargeStatus::canMove(ChargeStatus::PENDING, ChargeStatus::IN_REVIEW));
        $this->assertTrue(ChargeStatus::canMove(ChargeStatus::IN_REVIEW, ChargeStatus::PAID));
        $this->assertTrue(ChargeStatus::canMove(ChargeStatus::IN_REVIEW, ChargeStatus::PENDING));
        $this->assertFalse(ChargeStatus::canMove(ChargeStatus::PAID, ChargeStatus::PENDING));
        $this->assertFalse(ChargeStatus::canMove(ChargeStatus::IN_REVIEW, ChargeStatus::CANCELLED));
        $this->assertFalse(ChargeStatus::canMove(ChargeStatus::CANCELLED, ChargeStatus::PENDING));
    }

    public function testPaidChargeCannotBeCancelled(): void
    {
        $this->expectException(\DomainException::class);
        ChargeStatus::assertMove(ChargeStatus::PAID, ChargeStatus::CANCELLED);
    }

    public function testPaymentOutcomeDrivesChargeStatus(): void
    {
        $this->assertSame(ChargeStatus::PAID, PaymentStatus::chargeStatusAfter(PaymentStatus::CONFIRMED));
        $this->assertSame(ChargeStatus::PENDING, PaymentStatus::chargeStatusAfter(PaymentStatus::REJECTED));
        $this->assertTrue(PaymentStatus::isReviewable(PaymentStatus::SUBMITTED));
        $this->assertFalse(PaymentStatus::isReviewable(PaymentStatus::CONFIRMED));
    }

    // ------------------------------------------------------------------ tabs

    public function testOnlyEnabledCategoriesShowUntilTheyHaveCharges(): void
    {
        $this->assertSame([ChargeCategory::CERTIFICATE, ChargeCategory::ANNUAL_FEE], array_keys(ChargeCategory::tabs()));
        $this->assertSame(
            [ChargeCategory::CERTIFICATE, ChargeCategory::CHAMPIONSHIP, ChargeCategory::ANNUAL_FEE],
            array_keys(ChargeCategory::tabs([ChargeCategory::CHAMPIONSHIP]))
        );
    }
}
