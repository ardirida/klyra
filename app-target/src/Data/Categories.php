<?php
declare(strict_types=1);

namespace Wf\Data;

use PDO;

/**
 * Le categorie di spesa in vigore, in ordine di gruppo, posizione e codice.
 *
 * Non estende la base dei depositi: le categorie non hanno un proprietario.
 */
final class Categories
{
    /** Le colonne lette. */
    public const COLUMNS = 'code, label, bucket, color';

    /** La categoria predefinita, la stessa della colonna. */
    public const DEFAULT_CODE = 'other';

    /** La categoria delle rate dei finanziamenti. */
    public const DEBT_CODE = 'debt';

    /** La lunghezza massima di un codice. */
    public const CODE_MAX = 40;

    /** Lavora sulla connessione al database che riceve. */
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Le categorie selezionabili, senza paginazione: sono poche decine.
     *
     * @return list<array{code: string, label: string, bucket: string, color: string}>
     */
    public function listed(): array
    {
        $statement = $this->pdo->prepare(
            'SELECT ' . self::COLUMNS . ' FROM wf_categories WHERE active = 1'
            . ' ORDER BY bucket, sort_order, code',
        );

        $statement->execute();

        return array_map(
            static fn (array $row): array => [
                'code' => (string) $row['code'],
                'label' => (string) $row['label'],
                'bucket' => (string) $row['bucket'],
                'color' => (string) $row['color'],
            ],
            $statement->fetchAll(),
        );
    }
}
