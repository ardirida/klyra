<?php
declare(strict_types=1);

namespace Wf\Security;

use RuntimeException;
use Wf\Core\Idempotency;
use Wf\Domain\SafeText;

/**
 * Il confine dichiarato di ogni rotta: quali campi arrivano, di che cosa sono fatti e quanto lunghi.
 *
 * Dallo stesso schema nascono il rifiuto e gli attributi del campo. Un campo non dichiarato fa fallire l'invio.
 */
final class Validator
{
    /** I parametri dell'indirizzo. */
    public const QUERY = 'query';

    /** I campi del corpo di un invio. */
    public const FORM = 'form';

    /** I file di un invio. */
    public const FILES = 'files';

    /** I tre gruppi, nell'ordine in cui si guardano. */
    public const GROUPS = [self::QUERY, self::FORM, self::FILES];

    /** Le chiavi della risposta di una rotta che risponde con dati. */
    public const REPLY = 'reply';

    /** La descrizione dei campi di una risposta, per la documentazione. */
    public const DOC = 'doc';

    /** Una riga di testo. */
    public const TEXT = FieldType::Text->value;

    /** Un testo su più righe. */
    public const BLOCK = FieldType::Block->value;

    /** Un indirizzo di posta, portato a minuscolo. */
    public const EMAIL = FieldType::Email->value;

    /** Una credenziale, che non si tocca. */
    public const SECRET = FieldType::Secret->value;

    /** Un numero con la virgola. */
    public const DECIMAL = FieldType::Decimal->value;

    /** Un numero intero. */
    public const NUMBER = FieldType::Number->value;

    /** Una data nella forma del browser. */
    public const DATE = FieldType::Date->value;

    /** Un codice a tempo o di ripristino. */
    public const CODE = FieldType::Code->value;

    /** Una scelta in un insieme chiuso. */
    public const CHOICE = FieldType::Choice->value;

    /** Un valore opaco di forma fissa. */
    public const PATTERN = FieldType::Pattern->value;

    /** Byte in base64 per indirizzi, prodotti da un dispositivo; il tetto è più largo per gli attestati. */
    public const ENCODED = FieldType::Encoded->value;

    /** La forma di un valore in base64 per indirizzi. */
    public const ENCODED_SHAPE = '/^[A-Za-z0-9_-]*$/';

    /** Il campo esca: il confine lo accetta senza giudicarlo. */
    public const DECOY = FieldType::Decoy->value;

    /** Un file caricato, di cui qui si guarda solo il peso. */
    public const FILE = FieldType::File->value;

    /** I tipi scritti a tastiera, controllati solo nei caratteri e nella lunghezza. */
    private const TYPED = [
        self::TEXT,
        self::BLOCK,
        self::EMAIL,
        self::SECRET,
        self::DECIMAL,
        self::NUMBER,
        self::DATE,
        self::CODE,
    ];

    /** Il tetto di caratteri di ciascun tipo: una dichiarazione lo abbassa, mai lo alza. */
    private const CEILING = [
        self::TEXT => 2000,
        self::BLOCK => 10000,
        self::EMAIL => 254,
        self::SECRET => 512,
        self::DECIMAL => 32,
        self::NUMBER => 20,
        self::DATE => 10,
        self::CODE => 32,
        self::CHOICE => 64,
        self::PATTERN => 256,
        self::ENCODED => 8192,
        self::DECOY => 2000,
    ];

    /** I campi che ogni invio porta senza dichiararli. */
    public const ENVELOPE = [Csrf::FIELD, Idempotency::FIELD];

    /**
     * Guarda un invio contro lo schema: valori normalizzati e campi rifiutati, senza lanciare niente. Pura.
     *
     * @param array<string, array<string, array<string, mixed>>> $schema gruppo verso campo verso dichiarazione
     * @param array<string, array<string, mixed>>                $input  gruppo verso valori arrivati
     * @return array{values: array<string, array<string, mixed>>, refused: list<string>}
     */
    public static function check(array $schema, array $input): array
    {
        $values = [];
        $refused = [];

        foreach (self::GROUPS as $group) {
            $declared = $schema[$group] ?? [];
            $arrived = $input[$group] ?? [];
            $normalised = [];

            foreach ($arrived as $field => $value) {
                $name = (string) $field;

                if (!isset($declared[$name])) {
                    if ($group === self::FORM && in_array($name, self::ENVELOPE, true)) {
                        $normalised[$name] = $value;

                        continue;
                    }

                    $refused[] = $name;
                    $normalised[$name] = $value;

                    continue;
                }

                $verdict = $group === self::FILES
                    ? self::checkedFile($value)
                    : self::checkedValue($declared[$name], $value);

                $normalised[$name] = $verdict['value'];

                if (!$verdict['accepted']) {
                    $refused[] = $name;
                }
            }

            foreach ($declared as $field => $declaration) {
                $name = (string) $field;

                if (($declaration['required'] ?? false) === true && !array_key_exists($name, $arrived)) {
                    $refused[] = $name;
                }
            }

            $values[$group] = $normalised;
        }

        return ['values' => $values, 'refused' => $refused];
    }

    /**
     * Gli attributi del campo per il browser, dalla stessa dichiarazione che rifiuta. Pura.
     *
     * @param array<string, mixed> $declaration
     * @return array{type: string, inputmode: ?string, autocomplete: ?string, maxlength: ?int}
     */
    public static function attributes(array $declaration): array
    {
        $type = self::typeOf($declaration);

        [$control, $inputmode] = match ($type) {
            self::BLOCK => ['area', null],
            self::EMAIL => ['email', 'email'],
            self::SECRET => ['password', null],
            self::DECIMAL => ['text', 'decimal'],
            self::NUMBER, self::CODE => ['text', 'numeric'],
            self::DATE => ['date', null],
            self::CHOICE => ['select', null],
            self::FILE => ['file', null],
            default => ['text', null],
        };

        $automatic = $declaration['autocomplete'] ?? ($type === self::CODE ? 'one-time-code' : null);

        return [
            'type' => $control,
            'inputmode' => $inputmode,
            'autocomplete' => is_string($automatic) ? $automatic : null,
            'maxlength' => in_array($type, [self::CHOICE, self::FILE, self::DECOY], true)
                ? null
                : self::limitOf($declaration),
        ];
    }

    /**
     * Quanti caratteri accetta un campo: il dichiarato o il tetto del suo tipo. Pura.
     *
     * @param array<string, mixed> $declaration
     */
    public static function limitOf(array $declaration): ?int
    {
        $type = self::typeOf($declaration);
        $ceiling = self::CEILING[$type] ?? null;

        if ($ceiling === null) {
            return null;
        }

        $declared = $declaration['max'] ?? null;

        return is_int($declared) && $declared > 0 && $declared < $ceiling ? $declared : $ceiling;
    }

    /**
     * Lo schema di una rotta, dal file accanto al suo controller; senza schema la richiesta fallisce.
     *
     * @return array<string, array<string, array<string, mixed>>>
     */
    public static function schemaFor(string $directory, string $controller, string $action): array
    {
        $tail = preg_replace('/^Wf\\\\Http\\\\/', '', $controller);
        $segments = explode('\\', (string) $tail);

        foreach ($segments as $segment) {
            if (preg_match('/^[A-Za-z][A-Za-z0-9]*$/', $segment) !== 1) {
                throw new RuntimeException('Nome di controller non utilizzabile come schema: ' . $controller);
            }
        }

        $name = array_pop($segments);
        $prefix = $segments === [] ? '' : strtolower(implode('/', $segments)) . '/';
        $file = $directory . '/' . $prefix . $name . '.php';

        if (!is_file($file)) {
            throw new RuntimeException('Schema di ingresso assente per ' . $controller . '.');
        }

        /** @var array<string, array<string, array<string, mixed>>> $schemas */
        $schemas = require $file;

        if (!isset($schemas[$action]) || !is_array($schemas[$action])) {
            throw new RuntimeException('Schema di ingresso assente per ' . $controller . '::' . $action . '.');
        }

        return $schemas[$action];
    }

    /**
     * Il tipo dichiarato da una voce; una voce senza tipo è scritta male. Pura.
     *
     * @param array<string, mixed> $declaration
     */
    private static function typeOf(array $declaration): string
    {
        $type = $declaration['type'] ?? null;

        if (!is_string($type) || (!isset(self::CEILING[$type]) && $type !== self::FILE)) {
            throw new RuntimeException('Voce di schema senza tipo utilizzabile.');
        }

        return $type;
    }

    /**
     * Un valore singolo contro la sua dichiarazione. Pura.
     *
     * @param array<string, mixed> $declaration
     * @return array{accepted: bool, value: mixed}
     */
    private static function checkedValue(array $declaration, mixed $value): array
    {
        $type = self::typeOf($declaration);

        if (!is_string($value)) {
            return ['accepted' => false, 'value' => $value];
        }

        $normalised = match ($type) {
            self::BLOCK => SafeText::canonical(SafeText::lines($value)),
            self::EMAIL => strtolower(SafeText::canonical($value)),
            self::SECRET, self::DECOY => $value,
            default => SafeText::canonical($value),
        };

        $clean = $type === self::BLOCK
            ? SafeText::isCleanBlock($normalised)
            : SafeText::isClean($normalised);

        if (!$clean) {
            return ['accepted' => false, 'value' => $normalised];
        }

        $limit = self::limitOf($declaration);

        if ($limit !== null && SafeText::length($normalised) > $limit) {
            return ['accepted' => false, 'value' => $normalised];
        }

        if ($normalised === '' || in_array($type, self::TYPED, true)) {
            return ['accepted' => true, 'value' => $normalised];
        }

        return ['accepted' => self::hasShape($type, $declaration, $normalised), 'value' => $normalised];
    }

    /**
     * La forma esatta dei tipi che la pagina compila da sé. Pura.
     *
     * @param array<string, mixed> $declaration
     */
    private static function hasShape(string $type, array $declaration, string $value): bool
    {
        if ($type === self::CHOICE) {
            $allowed = $declaration['values'] ?? null;

            if (!is_array($allowed)) {
                throw new RuntimeException('Voce di schema a scelta chiusa senza i suoi valori.');
            }

            return in_array($value, $allowed, true);
        }

        if ($type === self::PATTERN) {
            $shape = $declaration['shape'] ?? null;

            if (!is_string($shape)) {
                throw new RuntimeException('Voce di schema opaca senza la sua forma.');
            }

            $named = $declaration['values'] ?? [];

            return (is_array($named) && in_array($value, $named, true))
                || preg_match($shape, $value) === 1;
        }

        if ($type === self::ENCODED) {
            return preg_match(self::ENCODED_SHAPE, $value) === 1;
        }

        return true;
    }

    /**
     * Un caricamento contro la sua dichiarazione: la forma, non il peso. Pura.
     *
     * @return array{accepted: bool, value: mixed}
     */
    private static function checkedFile(mixed $value): array
    {
        $wellFormed = is_array($value)
            && is_string($value['tmp_name'] ?? null)
            && is_string($value['name'] ?? null)
            && is_int($value['size'] ?? null)
            && is_int($value['error'] ?? null);

        return ['accepted' => $wellFormed, 'value' => $value];
    }

    /**
     * Le chiavi che una rotta restituisce, o null se non ne dichiara; un nome ripetuto ferma la lettura. Pura.
     *
     * @param array<string, mixed> $schema lo schema di una singola azione
     * @return list<string>|null
     */
    public static function replyOf(array $schema): ?array
    {
        $declared = $schema[self::REPLY] ?? null;

        if ($declared === null) {
            return null;
        }

        if (!is_array($declared) || array_is_list($declared) === false) {
            throw new RuntimeException('Forma della risposta dichiarata male: si attende un elenco di nomi.');
        }

        $keys = [];

        foreach ($declared as $name) {
            if (!is_string($name) || preg_match('/^[a-z][a-z0-9_]*$/', $name) !== 1) {
                throw new RuntimeException('Nome di chiave della risposta non utilizzabile.');
            }

            if (in_array($name, $keys, true)) {
                throw new RuntimeException('Chiave della risposta dichiarata due volte: ' . $name . '.');
            }

            $keys[] = $name;
        }

        sort($keys);

        return $keys;
    }
}
