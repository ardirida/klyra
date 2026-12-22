<?php
declare(strict_types=1);

namespace Wf\Data;

use PDO;
use Wf\Security\Encryption;

/**
 * Riscrive con la chiave in vigore i valori cifrati con una chiave sostituita.
 *
 * Lavora a lotti e cede alle modifiche concorrenti; i valori che non si aprono si contano a parte.
 */
final class Rotation
{
    /** Quanti valori si riscrivono in un'esecuzione. */
    public const BATCH = 200;

    /**
     * Riscrive un lotto: prima le note dei movimenti, poi i segreti del secondo fattore.
     *
     * @return array{rewritten: int, unreadable: int}
     */
    public static function rewrite(PDO $pdo, Encryption $encryption, int $limit = self::BATCH): array
    {
        if ($limit < 1) {
            return ['rewritten' => 0, 'unreadable' => 0];
        }

        $done = self::rewriteNotes($pdo, $encryption, $limit);

        if ($done['rewritten'] >= $limit) {
            return $done;
        }

        $secrets = self::rewriteSecrets($pdo, $encryption, $limit - $done['rewritten']);

        return [
            'rewritten' => $done['rewritten'] + $secrets['rewritten'],
            'unreadable' => $done['unreadable'] + $secrets['unreadable'],
        ];
    }

    /**
     * Riscrive le note dei movimenti con una chiave sostituita, a pagine.
     *
     * @return array{rewritten: int, unreadable: int}
     */
    private static function rewriteNotes(PDO $pdo, Encryption $encryption, int $limit): array
    {
        $read = $pdo->prepare(
            'SELECT id, workspace_id, notes FROM wf_recurring_all'
            . ' WHERE id > :after AND notes IS NOT NULL AND LEFT(notes, :length) <> :head'
            . ' ORDER BY id LIMIT :limit'
        );
        $read->bindValue(':length', Encryption::HEAD_LENGTH, PDO::PARAM_INT);
        $read->bindValue(':head', $encryption->head());
        $read->bindValue(':limit', $limit, PDO::PARAM_INT);

        $write = $pdo->prepare(
            'UPDATE wf_recurring_all SET notes = :notes'
            . ' WHERE id = :id AND workspace_id = :workspace AND notes = :before'
        );

        $rewritten = 0;
        $unreadable = 0;
        $after = 0;

        do {
            $read->bindValue(':after', $after, PDO::PARAM_INT);
            $read->execute();
            $page = $read->fetchAll();

            foreach ($page as $row) {
                $after = (int) $row['id'];
                $before = (string) $row['notes'];
                $rotated = $encryption->rotate($before, Encryption::NOTES);

                if ($rotated === null) {
                    $unreadable++;

                    continue;
                }

                $write->execute([
                    'notes' => $rotated,
                    'id' => $after,
                    'workspace' => (int) $row['workspace_id'],
                    'before' => $before,
                ]);
                $rewritten += $write->rowCount();

                if ($rewritten >= $limit) {
                    break 2;
                }
            }
        } while (count($page) === $limit);

        return ['rewritten' => $rewritten, 'unreadable' => $unreadable];
    }

    /**
     * Riscrive i segreti del secondo fattore con una chiave sostituita, a pagine.
     *
     * @return array{rewritten: int, unreadable: int}
     */
    private static function rewriteSecrets(PDO $pdo, Encryption $encryption, int $limit): array
    {
        $read = $pdo->prepare(
            'SELECT id, totp_secret FROM wf_users'
            . ' WHERE id > :after AND totp_secret IS NOT NULL AND LEFT(totp_secret, :length) <> :head'
            . ' ORDER BY id LIMIT :limit'
        );
        $read->bindValue(':length', Encryption::HEAD_LENGTH, PDO::PARAM_INT);
        $read->bindValue(':head', $encryption->head());
        $read->bindValue(':limit', $limit, PDO::PARAM_INT);

        $write = $pdo->prepare(
            'UPDATE wf_users SET totp_secret = :secret WHERE id = :id AND totp_secret = :before'
        );

        $rewritten = 0;
        $unreadable = 0;
        $after = 0;

        do {
            $read->bindValue(':after', $after, PDO::PARAM_INT);
            $read->execute();
            $page = $read->fetchAll();

            foreach ($page as $row) {
                $after = (int) $row['id'];
                $before = (string) $row['totp_secret'];
                $rotated = $encryption->rotate($before, Encryption::SECOND_FACTOR);

                if ($rotated === null) {
                    $unreadable++;

                    continue;
                }

                $write->execute([
                    'secret' => $rotated,
                    'id' => $after,
                    'before' => $before,
                ]);
                $rewritten += $write->rowCount();

                if ($rewritten >= $limit) {
                    break 2;
                }
            }
        } while (count($page) === $limit);

        return ['rewritten' => $rewritten, 'unreadable' => $unreadable];
    }
}
