<?php
declare(strict_types=1);

namespace Wf\Core;

use RuntimeException;

/**
 * I documenti legali e la loro impronta, cioè la versione che una persona ha accettato:
 * il file che lo impagina più le frasi del catalogo che lo compongono.
 */
final class LegalText
{
    /** L'informativa che si accetta alla registrazione. */
    public const PRIVACY_NOTICE = 'privacy-notice.php';

    /** La dichiarazione di accessibilità: non si accetta, quindi nessuno ne conserva l'impronta. */
    public const ACCESSIBILITY_STATEMENT = 'accessibility-statement.php';

    /** I termini di servizio, letti come documento. */
    public const TERMS = 'terms.php';

    /** I soli documenti che esistono: un nome fuori da qui non si apre. */
    public const DOCUMENTS = [self::PRIVACY_NOTICE, self::ACCESSIBILITY_STATEMENT, self::TERMS];

    /** L'indirizzo per guasti, barriere e domande sui dati; lo leggono anche le pagine dei documenti e quella di errore. */
    public const REPORT_CHANNEL = 'security@k-lyra.it';

    /** La cartella che li contiene, relativa a questo file. */
    private const FOLDER = '/../View/legal/';

    /** La cartella del catalogo dei testi, relativa a questo file. */
    private const CATALOG = '/../View/text/';

    /**
     * Le chiavi del catalogo di ogni documento, nell'ordine di lettura.
     *
     * @var array<string, list<string>>
     */
    public const TEXTS = [
        self::PRIVACY_NOTICE => [
            'notice.version',
            'notice.intro',
            'notice.holder.heading',
            'notice.holder.text',
            'notice.data.heading',
            'notice.data.identity',
            'notice.data.content',
            'notice.data.log',
            'notice.purpose.heading',
            'notice.purpose.text',
            'notice.basis.heading',
            'notice.basis.text',
            'notice.recipients.heading',
            'notice.recipients.text',
            'notice.cookies.heading',
            'notice.cookies.text',
            'notice.cookies.storage',
            'notice.retention.heading',
            'notice.retention.text',
            'notice.retention.backups',
            'notice.rights.heading',
            'notice.rights.text',
            'notice.rights.consent',
            'notice.changes.heading',
            'notice.changes.text',
            'notice.contact.heading',
            'notice.contact.text',
        ],
        self::ACCESSIBILITY_STATEMENT => [
            'statement.intro',
            'statement.level.heading',
            'statement.level.threshold',
            'statement.level.contrast',
            'statement.level.keyboard',
            'statement.level.names',
            'statement.level.colour',
            'statement.level.motion',
            'statement.checks.heading',
            'statement.checks.machine',
            'statement.checks.people',
            'statement.checks.verified',
            'statement.gaps.heading',
            'statement.gaps.none',
            'statement.gaps.limits',
            'statement.gaps.platform',
            'statement.gaps.independent',
            'statement.gaps.narrow',
            'statement.gaps.forced',
            'statement.barrier.heading',
            'statement.barrier.write',
            'statement.barrier.details',
            'statement.barrier.reply',
        ],
    ];

    /**
     * Il percorso del documento. Il nome si confronta con l'elenco, non si compone.
     *
     * @throws RuntimeException se il documento non è fra quelli dichiarati
     */
    public static function path(string $document): string
    {
        if (!in_array($document, self::DOCUMENTS, true)) {
            throw new RuntimeException('Documento legale non dichiarato: ' . $document . '.');
        }

        return __DIR__ . self::FOLDER . $document;
    }

    /**
     * L'impronta del documento: il file che lo impagina più le sue frasi, nell'ordine dichiarato.
     *
     * @throws RuntimeException se il file non si legge
     */
    public static function fingerprint(string $document): string
    {
        $hash = hash_file('sha256', self::path($document));

        if ($hash === false) {
            throw new RuntimeException('Documento legale illeggibile: ' . $document . '.');
        }

        /** @var array<string, string> $catalog */
        $catalog = require __DIR__ . self::CATALOG . Language::DEFAULT . '.php';
        $sentences = [];

        foreach (self::TEXTS[$document] as $key) {
            $sentences[] = $key . "\n" . ($catalog[$key] ?? '');
        }

        return hash('sha256', $hash . "\n" . implode("\n", $sentences));
    }
}
