<?php
declare(strict_types=1);

namespace Wf\View;

use InvalidArgumentException;

/**
 * Il nome con cui due schermate dichiarano di parlare della stessa cosa, per il passaggio fra documenti.
 *
 * I tipi sono un elenco chiuso: un carattere non valido farebbe scartare la dichiarazione in silenzio.
 */
final class Continuity
{
    public const ACCOUNT = ContinuitySubject::Account->value;

    public const MOVEMENT = ContinuitySubject::Movement->value;

    public const GOAL = ContinuitySubject::Goal->value;

    public const LOAN = ContinuitySubject::Loan->value;

    public const SCENARIO = ContinuitySubject::Scenario->value;

    /**
     * I tipi ammessi, con i nomi del glossario.
     *
     * @var list<string>
     */
    private const SUBJECTS = [
        self::ACCOUNT,
        self::GOAL,
        self::LOAN,
        self::MOVEMENT,
        self::SCENARIO,
    ];

    /** La parola dei disegni, fuori dall'elenco dei tipi. */
    private const DRAWING = 'drawing';

    /** Il prefisso di ogni nome, per non scontrarsi con quelli del foglio di stile. */
    private const PREFIX = 'wf';

    /**
     * Il nome di continuità di un oggetto.
     *
     * @throws InvalidArgumentException se il tipo non è ammesso o l'identificatore non è positivo
     */
    public static function name(string $subject, int $id): string
    {
        if (!in_array($subject, self::SUBJECTS, true)) {
            throw new InvalidArgumentException(
                'Tipo senza continuità dichiarata: ' . $subject,
            );
        }

        if ($id < 1) {
            throw new InvalidArgumentException(
                'Identificatore non positivo: ' . $id,
            );
        }

        return self::PREFIX . '-' . $subject . '-' . $id;
    }

    /**
     * Il nome di continuità di un disegno, dal nome del grafico.
     *
     * @param string $name minuscole, cifre e trattini
     * @throws InvalidArgumentException se il nome non vale in un foglio di stile
     */
    public static function drawing(string $name): string
    {
        if (preg_match('/^[a-z][a-z0-9-]*$/', $name) !== 1) {
            throw new InvalidArgumentException(
                'Nome di disegno non utilizzabile come identificativo: ' . $name,
            );
        }

        return self::PREFIX . '-' . self::DRAWING . '-' . $name;
    }
}
