<?php
declare(strict_types=1);

namespace Wf\Http\Api;

use Wf\Core\Routes;

/**
 * La documentazione dell'API pubblica, generata dalla tabella delle rotte e dagli schemi. Funzioni pure.
 */
final class Documentation
{
    /** La cartella degli schemi. */
    private const SCHEMAS = __DIR__ . '/../schemas/api';

    /** Il documento intero, in Markdown. */
    public static function markdown(): string
    {
        $schemas = self::schemas();
        $lines = [];
        $lines[] = '# API pubblica';
        $lines[] = '';
        $lines[] = 'Questo documento è generato dal contratto: la tabella delle rotte e gli schemi delle risposte. Non si scrive a mano, e una prova lo tiene uguale a quello che il codice serve davvero.';
        $lines[] = '';
        $lines[] = 'L\'autorità di una chiamata è una chiave dell\'API, che si crea dalle impostazioni e si presenta nell\'intestazione `Authorization` nella forma `Bearer <chiave>`. Ogni chiave vale solo per il proprio ambito e solo fino alla propria scadenza. Ogni risposta porta l\'intestazione `X-Klyra-Api-Version` con la versione che l\'ha servita.';
        $lines[] = '';
        $lines[] = sprintf('Un elenco arriva nella busta con `version`, `data` e `truncated`: `data` porta al più %d elementi, e `truncated` vale vero quando lo spazio ne ha di più.', Endpoint::LIMIT);
        $lines[] = '';

        $lines = array_merge($lines, self::versionLines(), self::scopeLines(), self::endpointLines($schemas));

        return implode("\n", $lines) . "\n";
    }

    /**
     * La sezione delle versioni.
     *
     * @return list<string>
     */
    private static function versionLines(): array
    {
        $lines = [];
        $lines[] = '## Versioni';
        $lines[] = '';
        $lines[] = 'La versione sta nel percorso. Una modifica incompatibile nasce su una versione nuova; la vecchia resta in servizio per ' . Catalog::sunsetDays() . ' giorni dopo, e un elemento in via di dismissione lo dichiara nella risposta con le intestazioni `Deprecation` e `Sunset`, dove `Sunset` porta la data della sua fine.';
        $lines[] = '';
        $lines[] = '| Versione | Stato | Fine |';
        $lines[] = '| --- | --- | --- |';

        foreach (Catalog::versions() as $version) {
            $lines[] = sprintf('| `%s` | %s | %s |', $version['name'], $version['status'] === 'active' ? 'attiva' : 'in dismissione', $version['sunset'] ?? 'nessuna');
        }

        $lines[] = '';

        return $lines;
    }

    /**
     * La sezione degli ambiti.
     *
     * @return list<string>
     */
    private static function scopeLines(): array
    {
        $lines = [];
        $lines[] = '## Ambiti';
        $lines[] = '';
        $lines[] = 'Una chiave porta uno o più ambiti, e ognuno le dà accesso a un indirizzo. L\'API pubblica legge e non scrive.';
        $lines[] = '';
        $lines[] = '| Ambito | Dà accesso a |';
        $lines[] = '| --- | --- |';

        foreach (Catalog::scopes() as $scope) {
            $lines[] = sprintf('| `%s` | `%s` |', $scope['name'], $scope['grants']);
        }

        $lines[] = '';

        return $lines;
    }

    /**
     * La sezione degli indirizzi, con i campi di ogni elemento.
     *
     * @param array<string, array<string, mixed>> $schemas
     * @return list<string>
     */
    private static function endpointLines(array $schemas): array
    {
        $lines = [];
        $lines[] = '## Indirizzi';
        $lines[] = '';

        foreach (Catalog::endpoints() as $endpoint) {
            $doc = self::docOf($endpoint['path'], $schemas);
            $lines[] = sprintf('### `%s %s`', $endpoint['method'], $endpoint['path']);
            $lines[] = '';

            if ($doc['summary'] !== '') {
                $lines[] = $doc['summary'];
                $lines[] = '';
            }

            $lines[] = '- Ambito richiesto: ' . ($endpoint['scope'] === '' ? 'nessuno, basta una chiave valida' : '`' . $endpoint['scope'] . '`');

            if ($endpoint['sunset'] !== null) {
                $lines[] = '- In via di dismissione, fine il ' . $endpoint['sunset'] . '. La risposta porta `Deprecation: true` e `Sunset` con questa data.';
            }

            $lines[] = '';

            if ($doc['item'] !== []) {
                $lines[] = 'Ogni elemento di `data`:';
                $lines[] = '';
                $lines[] = '| Campo | Tipo | Che cos\'è |';
                $lines[] = '| --- | --- | --- |';

                foreach ($doc['item'] as $field) {
                    $lines[] = sprintf('| `%s` | `%s` | %s |', $field['field'], $field['type'], $field['note']);
                }

                $lines[] = '';
            }
        }

        return $lines;
    }

    /**
     * Lo stesso contratto in OpenAPI 3.1. L'ambito sta in `x-klyra-scope`, la sicurezza è una chiave Bearer.
     *
     * @return array<string, mixed>
     */
    public static function openapi(): array
    {
        $schemas = self::schemas();
        $paths = [];

        foreach (Catalog::endpoints() as $endpoint) {
            $doc = self::docOf($endpoint['path'], $schemas);
            $headers = [
                'X-Klyra-Api-Version' => [
                    'description' => 'La versione dell\'API che ha servito la risposta.',
                    'schema' => ['type' => 'string'],
                ],
            ];

            if ($endpoint['sunset'] !== null) {
                $headers['Deprecation'] = [
                    'description' => 'Vale true: l\'indirizzo è in via di dismissione.',
                    'schema' => ['type' => 'string'],
                ];
                $headers['Sunset'] = [
                    'description' => 'La data in cui l\'indirizzo smette di rispondere, il ' . $endpoint['sunset'] . ', nella forma delle date HTTP.',
                    'schema' => ['type' => 'string'],
                ];
            }

            $operation = [
                'summary' => $doc['summary'],
                'security' => [['chiave' => []]],
                'x-klyra-scope' => $endpoint['scope'],
                'responses' => [
                    '200' => [
                        'description' => $doc['summary'] === '' ? 'La risposta riuscita.' : $doc['summary'],
                        'headers' => $headers,
                        'content' => ['application/json' => ['schema' => self::replySchema($doc['item'])]],
                    ],
                    'default' => [
                        'description' => 'Un errore, nella forma comune a ogni risposta di dati.',
                        'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Errore']]],
                    ],
                ],
            ];

            if ($endpoint['sunset'] !== null) {
                $operation['deprecated'] = true;
            }

            $paths[$endpoint['path']][strtolower($endpoint['method'])] = $operation;
        }

        return [
            'openapi' => '3.1.0',
            'info' => [
                'title' => 'API pubblica',
                'version' => Catalog::VERSION,
                'description' => 'Generato dal contratto: la tabella delle rotte e gli schemi delle risposte. Una modifica incompatibile nasce su una versione nuova; la vecchia resta in servizio per ' . Catalog::sunsetDays() . ' giorni dopo.',
            ],
            'paths' => $paths,
            'components' => [
                'securitySchemes' => [
                    'chiave' => [
                        'type' => 'http',
                        'scheme' => 'bearer',
                        'description' => 'Una chiave dell\'API, creata dalle impostazioni e presentata nell\'intestazione Authorization. Vale solo per il proprio ambito e fino alla propria scadenza.',
                    ],
                ],
                'schemas' => [
                    'Errore' => [
                        'type' => 'object',
                        'required' => \Wf\Core\Failure::FIELDS,
                        'properties' => [
                            \Wf\Core\Failure::STATUS => ['type' => 'integer'],
                            \Wf\Core\Failure::CODE => ['type' => 'string'],
                            \Wf\Core\Failure::TITLE => ['type' => 'string'],
                            \Wf\Core\Failure::TEXT => ['type' => 'string'],
                            \Wf\Core\Failure::REFERENCE => ['type' => ['string', 'null']],
                            \Wf\Core\Failure::RETRY_AFTER => ['type' => 'integer'],
                        ],
                    ],
                ],
            ],
        ];
    }

    /** Il documento OpenAPI in JSON leggibile, come si scrive su disco. */
    public static function openapiJson(): string
    {
        return json_encode(
            self::openapi(),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        ) . "\n";
    }

    /**
     * La forma di una risposta riuscita: la busta con `data`, oppure un oggetto per l'indice.
     *
     * @param list<array{field: string, type: string, note: string}> $item
     * @return array<string, mixed>
     */
    private static function replySchema(array $item): array
    {
        if ($item === []) {
            return ['type' => 'object'];
        }

        $properties = [];

        foreach ($item as $field) {
            $properties = self::withField(
                $properties,
                explode('.', $field['field']),
                ['type' => self::jsonType($field['type']), 'description' => $field['note']],
            );
        }

        return [
            'type' => 'object',
            'required' => ['version', 'data'],
            'properties' => [
                'version' => ['type' => 'string'],
                'data' => [
                    'type' => 'array',
                    'items' => ['type' => 'object', 'properties' => $properties],
                ],
            ],
        ];
    }

    /**
     * Mette un campo al suo posto: un nome con il punto è un campo dentro un oggetto.
     *
     * @param array<string, mixed> $properties
     * @param list<string>         $path
     * @param array<string, mixed> $leaf
     * @return array<string, mixed>
     */
    private static function withField(array $properties, array $path, array $leaf): array
    {
        $name = array_shift($path);

        if ($path === []) {
            $properties[$name] = $leaf;

            return $properties;
        }

        $inner = $properties[$name]['properties'] ?? [];
        $properties[$name] = ['type' => 'object', 'properties' => self::withField($inner, $path, $leaf)];

        return $properties;
    }

    /**
     * Il tipo dello schema in forma di JSON Schema: più tipi separati dalla barra diventano un elenco.
     *
     * @return string|list<string>
     */
    private static function jsonType(string $declared): string|array
    {
        $types = explode('|', $declared);

        return count($types) === 1 ? $types[0] : $types;
    }

    /**
     * Gli schemi dell'API, letti in uno scope a parte perché ogni file definisce variabili sue.
     *
     * @return array<string, array<string, mixed>>
     */
    private static function schemas(): array
    {
        $read = static fn (string $path): array => require $path;
        $files = [];

        foreach (['Index', 'Accounts', 'Movements', 'Goals'] as $file) {
            $files[$file] = $read(self::SCHEMAS . '/' . $file . '.php');
        }

        return $files;
    }

    /**
     * Il riassunto e i campi di un indirizzo, letti dal suo schema.
     *
     * @param array<string, array<string, mixed>> $schemas
     * @return array{summary: string, item: list<array{field: string, type: string, note: string}>}
     */
    private static function docOf(string $path, array $schemas): array
    {
        [$file, $action] = self::routeOf($path);
        $doc = $schemas[$file][$action]['doc'] ?? [];

        return [
            'summary' => (string) ($doc['summary'] ?? ''),
            'item' => is_array($doc['item'] ?? null) ? $doc['item'] : [],
        ];
    }

    /**
     * Il file di schema e l'azione di un percorso, come li dichiara la tabella delle rotte.
     *
     * @return array{0: string, 1: string}
     */
    private static function routeOf(string $path): array
    {
        return match ($path) {
            Routes::API_V1 => ['Index', 'index'],
            Routes::API_ACCOUNTS => ['Accounts', 'index'],
            Routes::API_MOVEMENTS => ['Movements', 'index'],
            Routes::API_GOALS => ['Goals', 'index'],
            Routes::API_EXPENSES => ['Movements', 'expenses'],
            default => throw new \RuntimeException('Indirizzo dell\'API senza schema: ' . $path),
        };
    }
}
