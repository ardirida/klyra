<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\Core\LegalText;
use Wf\Core\Response;
use Wf\Core\Routes;
use Wf\Core\ConfigSchema;
use Wf\Security\Destination;
use Wf\View\Formatter;

/**
 * I documenti del prodotto: informativa, dichiarazione di accessibilità e condizioni d'uso.
 *
 * I percorsi sono aperti anche a registrazioni chiuse.
 */
final class Legal
{
    /** Il giorno dell'ultima verifica con due lettori di schermo. */
    public const LAST_ACCESSIBILITY_REVIEW = '2026-09-14';

    /** Il giorno dell'ultimo aggiornamento dell'informativa. */
    public const PRIVACY_NOTICE_UPDATED = '2026-10-06';

    /** L'indirizzo per segnalare una barriera: lo stesso di security.txt. */
    public const REPORT_CHANNEL = LegalText::REPORT_CHANNEL;

    /** Riceve il contesto della richiesta: da lì vengono preferenze e testi. */
    public function __construct(private readonly Context $context)
    {
    }

    /**
     * Le frasi di un documento, dal catalogo e nell'ordine dichiarato.
     *
     * @return array<string, string>
     */
    private function document(string $name): array
    {
        $sentences = [];

        foreach (LegalText::TEXTS[$name] as $key) {
            $sentences[$key] = $this->context->text($key);
        }

        return $sentences;
    }

    /** L'informativa, con il ritorno alla registrazione o all'accesso. */
    public function notice(): Response
    {
        $back = Destination::internal(Routes::SIGN_UP, $this->context->routes()) ?? Routes::SIGN_IN;

        return Response::revalidated(Response::STATUS_OK, Response::view(LegalText::path(LegalText::PRIVACY_NOTICE), [
            'view' => $this->context->viewAttributes(),
            'colophon' => $this->context->colophon(),
            'title' => $this->context->text('notice.title'),
            'name' => $this->context->text('app.name'),
            'share' => $this->context->share(),
            'version' => substr(LegalText::fingerprint(LegalText::PRIVACY_NOTICE), 0, 12),
            'updated' => Formatter::date(self::PRIVACY_NOTICE_UPDATED) ?? self::PRIVACY_NOTICE_UPDATED,
            'channel' => $this->context->config()->text(ConfigSchema::PRIVACY_CONTACT),
            'back' => $back,
            'backLabel' => $this->context->text($back === Routes::SIGN_UP ? 'signup.title' : 'error.action.signin'),
            'document' => $this->document(LegalText::PRIVACY_NOTICE),
        ]));
    }

    /** La dichiarazione di accessibilità. */
    public function statement(): Response
    {
        return Response::revalidated(Response::STATUS_OK, Response::view(LegalText::path(LegalText::ACCESSIBILITY_STATEMENT), [
            'view' => $this->context->viewAttributes(),
            'colophon' => $this->context->colophon(),
            'title' => $this->context->text('statement.title'),
            'name' => $this->context->text('app.name'),
            'share' => $this->context->share(),
            'verified' => Formatter::date(self::LAST_ACCESSIBILITY_REVIEW),
            'channel' => self::REPORT_CHANNEL,
            'back' => Routes::HOME,
            'backLabel' => $this->context->text('statement.back'),
            'document' => $this->document(LegalText::ACCESSIBILITY_STATEMENT),
        ]));
    }
    /** I termini del servizio. */
    public function terms(): Response
    {
        return Response::revalidated(Response::STATUS_OK, Response::view(LegalText::path(LegalText::TERMS), [
            'view' => $this->context->viewAttributes(),
            'colophon' => $this->context->colophon(),
            'title' => $this->context->text('terms.title'),
            'name' => $this->context->text('app.name'),
            'share' => $this->context->share(),
            'back' => Routes::HOME,
            'backLabel' => $this->context->text('terms.back'),
        ]));
    }
}
