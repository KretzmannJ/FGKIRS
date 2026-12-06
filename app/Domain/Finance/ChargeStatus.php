<?php

namespace Domain\Finance;

/**
 * Life of one debt: pending → in_review (receipt sent) → paid (federation confirmed).
 * A rejected payment sends its charges back to pending. Only pending charges can be cancelled.
 */
final class ChargeStatus
{
    public const PENDING   = 'pending';
    public const IN_REVIEW = 'in_review';
    public const PAID      = 'paid';
    public const CANCELLED = 'cancelled';

    private const TRANSITIONS = [
        self::PENDING   => [self::IN_REVIEW, self::PAID, self::CANCELLED],
        self::IN_REVIEW => [self::PENDING, self::PAID],
        self::PAID      => [],
        self::CANCELLED => [],
    ];

    private const LABELS = [
        self::PENDING   => 'Em aberto',
        self::IN_REVIEW => 'Em análise',
        self::PAID      => 'Pago',
        self::CANCELLED => 'Cancelado',
    ];

    private const BADGES = [
        self::PENDING   => 'bg-amber-100 text-amber-800',
        self::IN_REVIEW => 'bg-blue-100 text-blue-800',
        self::PAID      => 'bg-green-100 text-green-800',
        self::CANCELLED => 'bg-slate-200 text-slate-600',
    ];

    public static function canMove(string $from, string $to): bool
    {
        return in_array($to, self::TRANSITIONS[$from] ?? [], true);
    }

    /** @throws \DomainException */
    public static function assertMove(string $from, string $to): void
    {
        if (!self::canMove($from, $to)) {
            throw new \DomainException(sprintf(
                'Não é possível mudar a cobrança de "%s" para "%s".',
                self::label($from),
                self::label($to)
            ));
        }
    }

    public static function label(string $status): string
    {
        return self::LABELS[$status] ?? $status;
    }

    public static function badge(string $status): string
    {
        return self::BADGES[$status] ?? 'bg-slate-100 text-slate-700';
    }

    /** Statuses the dojo still has to act on or wait for. */
    public static function open(): array
    {
        return [self::PENDING, self::IN_REVIEW];
    }
}
