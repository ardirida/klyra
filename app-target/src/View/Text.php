<?php
declare(strict_types=1);

namespace Wf\View;

use RuntimeException;
use Wf\Core\Language;
use Wf\Core\Logger;

/**
 * Il catalogo dei testi per chi compone una pagina: una chiave entra, una frase esce.
 *
 * Sostituisce i segnaposto e sceglie il plurale. Una chiave mancante ferma tutto in sviluppo e in
 * produzione stampa la chiave; un segnaposto senza valore resta in vista.
 */
final class Text
{
    /** I caratteri che aprono e chiudono un segnaposto. */
    public const OPEN = '{';
    public const CLOSE = '}';

    /** Il nome di un segnaposto: una parola, mai un numero d'ordine, perché l'ordine cambia fra le lingue. */
    public const NAME_SHAPE = '/^[a-z][a-zA-Z0-9]*$/';

    /** I suffissi delle due forme di quantità. */
    public const ONE = PluralForm::One->value;
    public const MANY = PluralForm::Many->value;

    /** Il segnaposto della quantità nelle frasi di plurale. */
    public const COUNT = 'count';

    /** L'evento di registro di una chiave mancante. */
    public const MISSING_EVENT = 'text.missing';
    public const MISSING_OUTCOME = 'missing';

    /**
     * Riceve il catalogo dei testi e se una chiave mancante deve fermare tutto, come nelle prove, o solo finire nel
     * registro.
     *
     * @param array<string, string> $catalog
     * @param bool $strict se una chiave mancante ferma tutto
     * @param ?Logger $logger dove va la segnalazione quando non ferma
     */
    public function __construct(
        private readonly array $catalog,
        private readonly bool $strict,
        private readonly ?Logger $logger = null,
    ) {
    }

    /**
     * Riempie i segnaposto con i valori per nome; un buco senza valore resta scritto.
     *
     * @param array<string, string|int> $values
     */
    public static function fill(string $sentence, array $values): string
    {
        if ($values === []) {
            return $sentence;
        }

        $names = [];
        $written = [];

        foreach ($values as $name => $value) {
            if (preg_match(self::NAME_SHAPE, (string) $name) !== 1) {
                throw new RuntimeException('Nome di segnaposto non in forma di parola inglese: ' . $name . '.');
            }

            $names[] = self::OPEN . $name . self::CLOSE;
            $written[] = (string) $value;
        }

        return str_replace($names, $written, $sentence);
    }

    /**
     * Il catalogo di una lingua, o quello predefinito se la lingua non ne ha uno.
     *
     * @return array<string, string>
     */
    public static function catalog(string $language): array
    {
        $language = Language::normalise($language);
        $file = __DIR__ . '/text/' . $language . '.php';

        /** @var array<string, string> $catalog */
        $catalog = require (is_file($file) ? $file : __DIR__ . '/text/' . Language::DEFAULT . '.php');

        return $catalog;
    }

    /**
     * Il catalogo intero.
     *
     * @return array<string, string>
     */
    public function all(): array
    {
        return $this->catalog;
    }

    /**
     * La frase di una chiave, con i valori al posto dei segnaposto.
     *
     * @param array<string, string|int> $values
     */
    public function t(string $key, array $values = []): string
    {
        return self::fill($this->of($key), $values);
    }

    /**
     * La frase di una quantità nella forma giusta; lo zero prende la seconda: "nessun movimento".
     *
     * @param array<string, string|int> $values
     */
    public function tp(string $key, int $count, array $values = []): string
    {
        $form = $key . ($count === 1 ? self::ONE : self::MANY);

        return self::fill($this->of($form), $values + [self::COUNT => $count]);
    }

    /** La frase così com'è nel catalogo; una chiave mancante si ferma o si segnala. */
    private function of(string $key): string
    {
        $sentence = $this->catalog[$key] ?? null;

        if (is_string($sentence)) {
            return $sentence;
        }

        if ($this->strict) {
            throw new RuntimeException('Chiave assente dal catalogo dei testi: ' . $key . '.');
        }

        $this->logger?->write(
            Logger::WARNING,
            self::MISSING_EVENT,
            self::MISSING_OUTCOME,
            'Chiave assente dal catalogo dei testi: ' . $key . '.',
        );

        return $key;
    }

    /** Se il catalogo conosce una chiave. */
    public function has(string $key): bool
    {
        return array_key_exists($key, $this->catalog);
    }
}
