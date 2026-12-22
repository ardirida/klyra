<?php
declare(strict_types=1);

namespace Wf\Core;

/** La carta d'identità del codice in esecuzione, letta dalla prima riga del manifesto del rilascio. */
final class Release
{
    /** La versione del prodotto, in versionamento semantico: è la voce più recente di CHANGELOG.md. */
    public const VERSION = '0.5.0';

    /** La forma di una revisione: larga quanto un commit o un'etichetta, senza spazi né markup. */
    public const REVISION_SHAPE = '/^[0-9a-zA-Z._\-]{1,40}$/';

    /** La forma di un istante scritto con fuso orario. */
    private const MOMENT_SHAPE = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+\-]\d{2}:\d{2})$/';

    /** La forma del nome di una cartella di versione. */
    private const NAME_SHAPE = '/^[0-9A-Za-z._\-]{1,64}$/';

    /** Fin dove si legge la prima riga del manifesto. */
    private const HEADER_MAX_BYTES = 4096;

    /** La versione in servizio, letta dal suo manifesto: revisione, data, nome e numero dei file. */
    private function __construct(
        public readonly string $revision,
        public readonly ?string $builtAt,
        public readonly ?string $name,
        public readonly ?int $files,
    ) {
    }

    /** Legge la prima riga del manifesto senza caricare il file intero. */
    public static function read(string $manifest): ?self
    {
        if (!is_file($manifest) || !is_readable($manifest)) {
            return null;
        }

        $handle = fopen($manifest, 'rb');

        if ($handle === false) {
            return null;
        }

        $first = fgets($handle, self::HEADER_MAX_BYTES);
        fclose($handle);

        return is_string($first) ? self::fromHeader($first) : null;
    }

    /** Che cosa dice la prima riga del manifesto; senza una revisione valida non nasce nessun oggetto. */
    public static function fromHeader(string $line): ?self
    {
        $fields = preg_split('/\s+/', trim($line)) ?: [];
        $revision = $fields[0] ?? '';

        if ($revision === '' || preg_match(self::REVISION_SHAPE, $revision) !== 1) {
            return null;
        }

        $moment = $fields[1] ?? '';
        $name = $fields[2] ?? '';
        $files = $fields[3] ?? '';

        return new self(
            $revision,
            preg_match(self::MOMENT_SHAPE, $moment) === 1 ? $moment : null,
            preg_match(self::NAME_SHAPE, $name) === 1 ? $name : null,
            preg_match('/^\d{1,9}$/', $files) === 1 ? (int) $files : null,
        );
    }

    /** La revisione pronta per un commento HTML: due trattini di seguito diventano uno. */
    public function revisionInComment(): string
    {
        return (string) preg_replace('/-{2,}/', '-', $this->revision);
    }
}
