<?php

namespace Services;

use Core\Database;
use Domain\Certificate\CertificateText;
use Domain\Finance\ChargeRules;
use Helpers\CertificateBackground;
use Helpers\Format;
use Helpers\RichText;
use Repositories\CertificateRepository;

class CertificateService
{
    /** O servidor não define fuso; "hoje" precisa ser o do usuário, não o do host. */
    private const TIMEZONE = 'America/Sao_Paulo';

    public function __construct(
        private CertificateRepository $certificates = new CertificateRepository(),
        private FinanceService $finance = new FinanceService()
    ) {
    }

    /**
     * Texto inicial do pop-up, montado com o cadastro atual do atleta.
     *
     * @return array{label: string, date: string, body_html: string, style_name: string, charge: array|null}
     * @throws \DomainException quando falta algo no cadastro; a mensagem é exibida ao usuário
     */
    public function draft(int $athleteId): array
    {
        $ctx = $this->context($athleteId);
        $label = CertificateText::graduationLabel($ctx['belt_name']);
        $today = $this->today();
        $quote = $this->quote($ctx);

        return [
            'charge'     => $quote === null ? null : [
                'amount'       => $quote['total'],
                'amount_label' => Format::money($quote['total']),
                'item_label'   => $quote['item_label'],
                'is_copy'      => $quote['code'] === ChargeRules::CERTIFICATE_COPY,
                'dojo_name'    => $ctx['dojo_name'],
            ],
            'label'      => $label,
            'date'       => $today->format('Y-m-d'),
            'style_name' => $ctx['style_name'],
            'body_html'  => CertificateText::defaultBody(
                $ctx['full_name'],
                (string) $ctx['gender'],
                $label,
                $ctx['style_name'],
                $today,
                (string) $ctx['dojo_city'],
                (string) $ctx['dojo_state'],
                $ctx['dojo_name']
            ),
        ];
    }

    /**
     * Valida, sanitiza e grava o certificado emitido. O texto editado é guardado como foi emitido:
     * mudar o cadastro depois não altera certificados antigos.
     *
     * The charge for the dojo is created in the same transaction. $billing: accepted (the user
     * confirmed the price), expected_amount (price shown to the user), waive (president only: the
     * charge is recorded as cancelled, for the audit trail).
     *
     * @throws \DomainException com mensagem para o usuário
     */
    public function issue(int $athleteId, string $bodyHtml, string $label, string $date, int $userId, array $billing = []): int
    {
        $ctx = $this->context($athleteId);

        // "!" zera a hora: sem ele a data vem com o horário atual e "hoje" seria maior que a meia-noite de hoje
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date, new \DateTimeZone(self::TIMEZONE));
        if (!$parsed || $parsed->format('Y-m-d') !== $date) {
            throw new \DomainException('Informe uma data de graduação válida.');
        }
        if ($parsed > $this->today()) {
            throw new \DomainException('A data da graduação não pode ser futura.');
        }

        $label = trim(strip_tags($label));
        if ($label === '' || mb_strlen($label) > 60) {
            throw new \DomainException('Informe a graduação (até 60 caracteres) que aparece ao lado do kanji.');
        }

        $body = RichText::sanitize($bodyHtml);
        if (RichText::plainText($body) === '') {
            throw new \DomainException('O texto do certificado não pode ficar vazio.');
        }

        $pdo = Database::getInstance()->getConnection();
        $pdo->beginTransaction();

        try {
            // Serializes issuing for this athlete: the "second copy" price depends on what exists
            $this->certificates->lockAthlete($athleteId);
            $quote = $this->quote($ctx);
            $waive = !empty($billing['waive']);

            if ($quote !== null && !$waive) {
                if (empty($billing['accepted'])) {
                    throw new \DomainException('Confirme o custo de ' . Format::money($quote['total']) . ' para gerar o certificado.');
                }
                $expected = Format::parseMoney((string) ($billing['expected_amount'] ?? ''));
                if ($expected !== null && abs($expected - $quote['total']) >= 0.01) {
                    throw new \DomainException('O custo do certificado mudou para ' . Format::money($quote['total']) . '. Feche e abra o pop-up para confirmar o novo valor.');
                }
            }

            $id = $this->certificates->create([
                'athlete_id'       => $athleteId,
                'style_id'         => (int) $ctx['style_id'],
                'graduation_id'    => (int) $ctx['graduation_id'],
                'graduation_label' => $label,
                'graduation_date'  => $date,
                'body_html'        => $body,
                'issued_by'        => $userId,
            ]);

            if ($quote !== null) {
                $this->finance->recordCharge(
                    (int) $ctx['dojo_id'],
                    $quote,
                    ($quote['code'] === ChargeRules::CERTIFICATE_COPY ? '2ª via – ' : '') . 'Certificado ' . $label . ' – ' . $ctx['full_name'],
                    FinanceService::SOURCE_CERTIFICATE,
                    $id,
                    $athleteId,
                    $userId,
                    $waive ? 'Isento pelo Presidente' : null
                );
            }

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return $id;
    }

    /**
     * Deletes an issued certificate (printed by mistake). The dojo's debt for it stays (only the
     * president cancels charges); once a receipt was sent only the president can delete.
     *
     * @throws \DomainException
     */
    public function delete(int $certificateId, int $userId, bool $isAdmin): void
    {
        $pdo = Database::getInstance()->getConnection();
        $pdo->beginTransaction();

        try {
            $this->finance->beforeCertificateDelete($certificateId, $userId, $isAdmin);
            $this->certificates->delete($certificateId);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /** Price for this athlete now: second copy of the same graduation, black belt or plain. */
    private function quote(array $ctx): ?array
    {
        if (!$this->finance->available()) {
            return null;
        }

        $isCopy = $this->certificates->countForGraduation((int) $ctx['id'], (int) $ctx['graduation_id']) > 0;

        return $this->finance->quote(ChargeRules::certificateCode($isCopy, !empty($ctx['is_black_belt'])));
    }

    private function today(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('today', new \DateTimeZone(self::TIMEZONE));
    }

    /** @throws \DomainException */
    private function context(int $athleteId): array
    {
        $ctx = $this->certificates->context($athleteId);

        if (!$ctx) {
            throw new \DomainException('Atleta não encontrado.');
        }
        if (empty($ctx['graduation_id']) || empty($ctx['style_id'])) {
            throw new \DomainException('O atleta não tem graduação cadastrada. Atualize o cadastro do atleta e tente de novo.');
        }
        if (empty($ctx['certificate_background']) || !is_file(CertificateBackground::directory() . '/' . $ctx['certificate_background'])) {
            throw new \DomainException(
                'O estilo ' . $ctx['style_name'] . ' ainda não tem a arte de fundo do certificado. '
                . 'Peça ao Presidente para enviá-la em Estilos.'
            );
        }

        return $ctx;
    }
}
