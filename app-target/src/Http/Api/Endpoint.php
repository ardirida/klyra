<?php
declare(strict_types=1);

namespace Wf\Http\Api;

use Wf\Core\Response;
use Wf\Core\Routes;
use Wf\Data\Settings;
use Wf\Http\Context;
use Wf\Security\Membership;

/**
 * La parte comune delle rotte dell'API pubblica: lettura in sola lettura e forma della risposta.
 */
abstract class Endpoint
{
    /** Righe massime per chiamata: oltre, la busta lo dice con «truncated». */
    public const LIMIT = 500;

    /** Riceve il contesto della richiesta, con la chiave già riconosciuta. */
    public function __construct(protected readonly Context $context)
    {
    }

    /** L'appartenenza con cui la chiamata legge. */
    protected function membership(): Membership
    {
        $membership = $this->context->apiMembership();

        if ($membership === null) {
            throw new \RuntimeException('Controller dell\'API costruito senza una credenziale.');
        }

        return $membership;
    }

    /** La moneta dei totali dello spazio. */
    protected function currency(): string
    {
        return (new Settings($this->context->database(), $this->membership()))->currency();
    }

    /**
     * Un importo in centesimi interi, con la moneta accanto.
     *
     * @return array{amount: int, currency: string}
     */
    protected function money(int $cents, string $currency): array
    {
        return ['amount' => $cents, 'currency' => $currency];
    }

    /**
     * La busta della risposta, con la versione. Si legge una riga oltre il tetto per sapere se tagliare.
     *
     * @param list<array<string, mixed>> $data
     */
    protected function collection(array $data): Response
    {
        return Response::json(Response::STATUS_OK, [
            'version' => 'v1',
            'data' => array_slice($data, 0, self::LIMIT),
            'truncated' => count($data) > self::LIMIT,
        ]);
    }
}
