<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\Core\LegalText;

/**
 * Il consenso all'informativa con l'impronta del testo letto, per l'invito e la registrazione.
 */
trait PrivacyConsent
{
    /**
     * Il consenso da registrare, con l'impronta del testo letto.
     *
     * @return array{purpose: string, document: string, hash: string, channel: string}
     */
    private function consent(): array
    {
        return [
            'purpose' => self::CONSENT_PURPOSE,
            'document' => LegalText::PRIVACY_NOTICE,
            'hash' => LegalText::fingerprint(LegalText::PRIVACY_NOTICE),
            'channel' => self::CONSENT_CHANNEL,
        ];
    }
}
