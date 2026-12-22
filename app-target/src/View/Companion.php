<?php
declare(strict_types=1);

namespace Wf\View;

/**
 * L'elenco accanto alla scheda di una sua riga, sugli schermi larghi.
 *
 * La riga guardata non porta il nome di continuità, che sta già sul titolo della scheda.
 */
final class Companion
{
    /** Le righe massime; una prova confronta questo numero con l'altra copia. */
    public const ROWS_MAX = 25;

    /**
     * La fila accanto alla scheda.
     *
     * @param array{id: string, title: string, subject: string} $list prefisso degli identificativi, nome dell'elenco e tipo di continuità
     * @param list<array{id: int, name: string, value: ?string, path: string}> $rows
     * @param int $current la riga guardata
     * @param array{label: string, path: string}|null $rest il collegamento all'elenco intero
     * @param string $empty la frase per una vista senza righe
     */
    public static function panel(array $list, array $rows, int $current, ?array $rest, string $empty): string
    {
        ['id' => $id, 'title' => $title, 'subject' => $subject] = $list;
        $items = [];

        foreach ($rows as $row) {
            $own = $row['id'] === $current;
            $items[] = [
                'name' => $row['name'],
                'value' => $row['value'],
                'path' => $row['path'],
                'current' => $own,
                'continuity' => $own ? null : Continuity::name($subject, $row['id']),
            ];
        }

        return Component::render(Component::COMPANION, [
            'id' => $id,
            'title' => $title,
            'items' => $items,
            'rest' => $rest,
            'empty' => $empty,
        ]);
    }
}
