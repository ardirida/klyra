<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\Core\Inbound;
use Wf\Core\Response;
use Wf\Core\Router;
use Wf\Core\SecurityHeaders;
use Wf\Core\Url;
use Wf\Core\ConfigSchema;
use Wf\Data\Violations as ViolationStore;
use Wf\Domain\CalendarDate;
use Wf\Domain\Violation;

/**
 * La raccolta dei rilievi della politica dei contenuti, mandati dal browser.
 *
 * Non chiede identità, non conserva indirizzi e riduce i valori ricevuti a un insieme chiuso.
 */
final class Violations
{
    /** La profondità massima del corpo letto, la stessa dei moduli. */
    public const MAX_DEPTH = Inbound::MAX_DEPTH;

    /** Riceve il contesto della richiesta: da lì vengono configurazione e database. */
    public function __construct(private readonly Context $context)
    {
    }

    /** Conta i rilievi arrivati. Risponde sempre allo stesso modo, per non dire quali forme si riconoscono. */
    public function collect(): Response
    {
        $body = $this->context->body();

        if ($body !== '') {
            $this->record(json_decode($body, true, self::MAX_DEPTH));
        }

        return Response::text(Response::STATUS_NO_CONTENT, '');
    }

    /**
     * Conta i rilievi del corpo decodificato.
     *
     * @param mixed $decoded
     */
    private function record(mixed $decoded): void
    {
        $reports = Violation::reports($decoded);

        if ($reports === []) {
            return;
        }

        $store = new ViolationStore($this->context->database(), $this->context->logger());
        $day = CalendarDate::today($this->context->now());
        $declared = SecurityHeaders::directives();
        $origin = $this->origin();

        foreach ($reports as $report) {
            $store->add(
                $day,
                Violation::directiveOf($report['directive'], $declared),
                Violation::sourceOf($report['blocked'], $origin),
                $this->routeOf($report['document']),
            );
        }
    }

    /** La rotta dichiarata del documento, vuota se non è nostra: mai il percorso arrivato, che si può inventare. */
    private function routeOf(string $document): string
    {
        if ($document === '') {
            return '';
        }

        $route = Router::resolve($this->context->routes(), 'GET', Router::path($document));

        return $route === null ? '' : (string) $route['path'];
    }

    /** La nostra origine, presa dall'indirizzo di base e non dagli header. */
    private function origin(): string
    {
        return Url::origin($this->context->config()->text(ConfigSchema::APP_BASE_URL));
    }
}
