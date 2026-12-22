<?php
declare(strict_types=1);

namespace Wf\Http\Api;

use Wf\Core\Response;
use Wf\Data\Recurring as Store;
use Wf\Domain\Movement;

/**
 * I movimenti ricorrenti di uno spazio, per l'API pubblica, e la forma con le sole uscite in dismissione.
 */
final class Movements extends Endpoint
{
    /** L'elenco di tutti i movimenti dello spazio, per l'API. */
    public function index(): Response
    {
        return $this->list(null);
    }

    /** Le sole uscite: la stessa lista con il verso filtrato. */
    public function expenses(): Response
    {
        return $this->list(Movement::OUTGOING);
    }

    /** L'elenco dei movimenti, tutti oppure solo in un verso. */
    private function list(?string $direction): Response
    {
        $store = new Store($this->context->database(), $this->membership());
        $currency = $this->currency();
        $data = [];

        foreach ($store->apiList(self::LIMIT + 1, $direction) as $row) {
            $data[] = [
                'id' => (string) $row['public_id'],
                'name' => (string) $row['name'],
                'direction' => (string) $row['direction'],
                'amount' => $this->money((int) $row['amount_cents'], $currency),
                'frequency' => (string) $row['frequency'],
                'category' => (string) $row['category_code'],
                'essential' => (int) $row['essential'] === 1,
            ];
        }

        return $this->collection($data);
    }
}
