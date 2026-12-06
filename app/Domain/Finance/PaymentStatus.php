<?php

namespace Domain\Finance;

/**
 * One payment covers many charges. Manual Pix: submitted (receipt sent) → confirmed | rejected by the president.
 * A future gateway (Asaas, bank API) creates the payment as awaiting_gateway and its webhook confirms it.
 */
final class PaymentStatus
{
    public const SUBMITTED        = 'submitted';
    public const AWAITING_GATEWAY = 'awaiting_gateway';
    public const CONFIRMED        = 'confirmed';
    public const REJECTED         = 'rejected';

    private const LABELS = [
        self::SUBMITTED        => 'Aguardando confirmação',
        self::AWAITING_GATEWAY => 'Aguardando pagamento',
        self::CONFIRMED        => 'Confirmado',
        self::REJECTED         => 'Recusado',
    ];

    private const BADGES = [
        self::SUBMITTED        => 'bg-blue-100 text-blue-800',
        self::AWAITING_GATEWAY => 'bg-amber-100 text-amber-800',
        self::CONFIRMED        => 'bg-green-100 text-green-800',
        self::REJECTED         => 'bg-red-100 text-red-800',
    ];

    public static function isReviewable(string $status): bool
    {
        return in_array($status, [self::SUBMITTED, self::AWAITING_GATEWAY], true);
    }

    public static function label(string $status): string
    {
        return self::LABELS[$status] ?? $status;
    }

    public static function badge(string $status): string
    {
        return self::BADGES[$status] ?? 'bg-slate-100 text-slate-700';
    }

    /** Charge status that follows each payment outcome. */
    public static function chargeStatusAfter(string $paymentStatus): string
    {
        return match ($paymentStatus) {
            self::CONFIRMED => ChargeStatus::PAID,
            self::REJECTED  => ChargeStatus::PENDING,
            default         => ChargeStatus::IN_REVIEW,
        };
    }
}
