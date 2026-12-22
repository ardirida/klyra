<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\Core\Response;
use Wf\Core\Routes;

/** Elenco e accantonato di un obiettivo, comuni a obiettivi e scenari. */
trait SavingsScreen
{
    /** L'elenco, con l'avviso dell'invio precedente. */
    public function index(): Response
    {
        $this->identity();

        return Response::html(Response::STATUS_OK, $this->listPage(
            $this->blank(),
            [],
            $this->noticeFor($this->context->query(Routes::OUTCOME), $this->context->query(Routes::UNDO)),
        ));
    }

    /**
     * Il saldo del conto associato, zero senza conto, null se è in un'altra valuta.
     *
     * @param array<string, mixed> $goal
     */
    private function savedOn(array $goal, string $currency): ?int
    {
        if ($goal['account_id'] === null || $goal['account_currency'] === null) {
            return 0;
        }

        if ((string) $goal['account_currency'] !== $currency) {
            return null;
        }

        return (int) $goal['account_balance_cents'];
    }
}
