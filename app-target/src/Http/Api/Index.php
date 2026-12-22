<?php
declare(strict_types=1);

namespace Wf\Http\Api;

use Wf\Core\Response;

/**
 * La radice dell'API pubblica: versioni, ambiti e indirizzi offerti. Basta una chiave valida.
 */
final class Index extends Endpoint
{
    /** Che cosa offre l'API: versione, permessi e indirizzi. */
    public function index(): Response
    {
        return Response::json(Response::STATUS_OK, [
            'version' => Catalog::VERSION,
            'versions' => Catalog::versions(),
            'sunset_days' => Catalog::sunsetDays(),
            'scopes' => Catalog::scopes(),
            'endpoints' => Catalog::endpoints(),
        ]);
    }
}
