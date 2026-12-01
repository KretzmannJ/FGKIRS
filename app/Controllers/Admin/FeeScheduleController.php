<?php

namespace Controllers\Admin;

use Controllers\Controller;
use Helpers\Auth;
use Helpers\Csrf;
use Helpers\Format;
use Models\FeeSchedule;

/** Fee schedule ("Tabela de Custas") editing: president (admin) only, enforced server-side. */
class FeeScheduleController extends Controller
{
    public function edit(): void
    {
        $this->assertAdmin();

        $this->view('admin/fees/form', [
            'schedule'  => FeeSchedule::get(),
            'available' => FeeSchedule::isAvailable(),
            'pageTitle' => 'Tabela de Custas',
        ]);
    }

    public function update(): void
    {
        $this->assertAdmin();

        if (!Csrf::validate($_POST['csrf_token'] ?? null)) {
            $_SESSION['error'] = 'Sessão expirada. Recarregue a página e tente novamente.';
            header('Location: /fgkirs-admin/fees');
            exit;
        }

        $period = trim($_POST['reference_period'] ?? '');
        if ($period === '') {
            $this->fail('Informe o período de referência (ex.: 2026/2027).');
        }

        $sections = [];
        foreach ((array) ($_POST['sections'] ?? []) as $rawSection) {
            $title = trim($rawSection['title'] ?? '');
            $items = [];

            foreach ((array) ($rawSection['items'] ?? []) as $rawItem) {
                $label = trim($rawItem['label'] ?? '');
                $fg    = Format::parseMoney($rawItem['fgkirs'] ?? '');
                $cb    = Format::parseMoney($rawItem['cbki'] ?? '');

                if ($label === '') {
                    if ($fg !== null || $cb !== null) {
                        $this->fail('Há valores sem descrição em "' . ($title ?: 'seção nova') . '". Preencha a descrição ou remova a linha.');
                    }
                    continue;
                }

                $items[] = ['id' => (int) ($rawItem['id'] ?? 0), 'label' => $label, 'fgkirs' => $fg, 'cbki' => $cb];
            }

            if ($title === '') {
                if ($items !== []) {
                    $this->fail('Toda seção precisa de um título.');
                }
                continue;
            }

            $sections[] = [
                'id'         => (int) ($rawSection['id'] ?? 0),
                'title'      => $title,
                'show_total' => !empty($rawSection['show_total']),
                'notes'      => trim($rawSection['notes'] ?? '') ?: null,
                'items'      => $items,
            ];
        }

        try {
            FeeSchedule::save([
                'reference_period' => $period,
                'highlight_title'  => trim($_POST['highlight_title'] ?? '') ?: null,
                'highlight_amount' => Format::parseMoney($_POST['highlight_amount'] ?? ''),
                'highlight_note'   => trim($_POST['highlight_note'] ?? '') ?: null,
                'general_notes'    => trim($_POST['general_notes'] ?? '') ?: null,
            ], $sections, (int) Auth::id());
        } catch (\Throwable $e) {
            error_log('FeeScheduleController::update error: ' . $e->getMessage());
            $this->fail('Não foi possível salvar a tabela. Verifique se a migration 014 foi aplicada.');
        }

        $_SESSION['success'] = 'Tabela de Custas atualizada com sucesso!';
        header('Location: /fgkirs-admin/fees');
        exit;
    }

    private function assertAdmin(): void
    {
        if (!Auth::isAdmin()) {
            header('Location: /fgkirs-admin');
            exit;
        }
    }

    private function fail(string $message): never
    {
        $_SESSION['error'] = $message;
        header('Location: /fgkirs-admin/fees');
        exit;
    }
}
