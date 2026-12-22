<?php
declare(strict_types=1);

namespace Wf\Http\Api;

use Wf\Core\Response;
use Wf\Data\Accounts as Store;

/**
 * I conti non archiviati di uno spazio, per l'API pubblica: identificativo pubblico e saldo in centesimi.
 */
final class Accounts extends Endpoint
{
    /** L'elenco dei conti dello spazio, per l'API. */
    public function index(): Response
    {
        $store = new Store($this->context->database(), $this->membership());
        $data = [];

        foreach ($store->apiList(self::LIMIT + 1) as $row) {
            $data[] = [
                'id' => (string) $row['public_id'],
                'name' => (string) $row['name'],
                'type' => (string) $row['type'],
                'liquid' => (int) $row['liquid'] === 1,
                'balance' => $this->money((int) $row['balance_cents'], (string) $row['currency']),
            ];
        }

        return $this->collection($data);
    }
}
