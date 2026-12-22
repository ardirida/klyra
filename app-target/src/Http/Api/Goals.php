<?php
declare(strict_types=1);

namespace Wf\Http\Api;

use Wf\Core\Response;
use Wf\Data\Goals as Store;

/**
 * Gli obiettivi di uno spazio, per l'API pubblica. La data è nulla quando non c'è una scadenza.
 */
final class Goals extends Endpoint
{
    /** L'elenco degli obiettivi dello spazio, per l'API. */
    public function index(): Response
    {
        $store = new Store($this->context->database(), $this->membership());
        $currency = $this->currency();
        $data = [];

        foreach ($store->apiList(self::LIMIT + 1) as $row) {
            $data[] = [
                'id' => (string) $row['public_id'],
                'name' => (string) $row['name'],
                'target' => $this->money((int) $row['amount_cents'], (string) ($row['account_currency'] ?? $currency)),
                'due' => $row['due_on'] === null ? null : (string) $row['due_on'],
                'status' => (string) $row['status'],
            ];
        }

        return $this->collection($data);
    }
}
