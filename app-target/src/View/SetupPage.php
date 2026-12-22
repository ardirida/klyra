<?php
declare(strict_types=1);

namespace Wf\View;

use Wf\Core\Environment;
use Wf\Security\Setup;

/**
 * Il contenuto della pagina di installazione, in quattro stati.
 *
 * A installazione fatta nessun campo, perché un estraneo potrebbe riscrivere la configurazione; le password
 * non tornano mai nel modulo.
 */
final class SetupPage
{
    /** Mancano dei requisiti: si dice solo che cosa manca. */
    public const BLOCKED = SetupState::Blocked->value;

    /** L'ambiente va bene: verifiche e modulo. */
    public const READY = SetupState::Ready->value;

    public const DONE = SetupState::Done->value;

    /** La configurazione esisteva già: non si tocca niente. */
    public const ALREADY = SetupState::Already->value;

    /**
     * I gruppi di campi nell'ordine in cui si compilano: codice, database, indirizzo, conto.
     *
     * @var list<array{title: string, fields: list<array{name: string, type: string, autocomplete: ?string, inputmode: ?string, maximum: ?int}>}>
     */
    private const GROUPS = [
        [
            'title' => 'setup.group.access',
            'fields' => [
                ['name' => 'code', 'type' => 'text', 'autocomplete' => 'off', 'inputmode' => null, 'maximum' => Setup::MAX_CODE_LENGTH],
            ],
        ],
        [
            'title' => 'setup.group.database',
            'fields' => [
                ['name' => 'db_host', 'type' => 'text', 'autocomplete' => 'off', 'inputmode' => null, 'maximum' => 255],
                ['name' => 'db_port', 'type' => 'text', 'autocomplete' => 'off', 'inputmode' => 'numeric', 'maximum' => 5],
                ['name' => 'db_name', 'type' => 'text', 'autocomplete' => 'off', 'inputmode' => null, 'maximum' => 64],
                ['name' => 'db_user', 'type' => 'text', 'autocomplete' => 'off', 'inputmode' => null, 'maximum' => 32],
                ['name' => 'db_password', 'type' => 'password', 'autocomplete' => 'new-password', 'inputmode' => null, 'maximum' => 255],
                ['name' => 'schema_user', 'type' => 'text', 'autocomplete' => 'off', 'inputmode' => null, 'maximum' => 32],
                ['name' => 'schema_password', 'type' => 'password', 'autocomplete' => 'new-password', 'inputmode' => null, 'maximum' => 255],
            ],
        ],
        [
            'title' => 'setup.group.address',
            'fields' => [
                ['name' => 'base_url', 'type' => 'url', 'autocomplete' => 'off', 'inputmode' => 'url', 'maximum' => 255],
                ['name' => 'allowed_hosts', 'type' => 'textarea', 'autocomplete' => 'off', 'inputmode' => null, 'maximum' => 1000],
                ['name' => 'email_sender', 'type' => 'email', 'autocomplete' => 'off', 'inputmode' => 'email', 'maximum' => 255],
            ],
        ],
        [
            'title' => 'setup.group.owner',
            'fields' => [
                ['name' => 'owner_name', 'type' => 'text', 'autocomplete' => 'name', 'inputmode' => null, 'maximum' => Setup::MAX_NAME_LENGTH],
                ['name' => 'owner_email', 'type' => 'email', 'autocomplete' => 'username', 'inputmode' => 'email', 'maximum' => Setup::MAX_EMAIL_LENGTH],
                ['name' => 'owner_password', 'type' => 'password', 'autocomplete' => 'new-password', 'inputmode' => null, 'maximum' => 512],
                ['name' => 'owner_password_repeat', 'type' => 'password', 'autocomplete' => 'new-password', 'inputmode' => null, 'maximum' => 512],
            ],
        ],
    ];

    /**
     * Il solo campo che si può lasciare vuoto: qualche database accetta solo la password vuota.
     *
     * @var list<string>
     */
    private const OPTIONAL_FIELDS = ['db_password'];

    /**
     * I valori della pagina, pronti da stampare.
     *
     * @param list<array{check: string, outcome: string, detail: string}> $report
     * @param array{form: array<string, string>, problems: list<string>, notice: ?string, configFile: ?string, token: string} $state
     * @param array<string, string> $text
     * @param array<string, mixed> $cookies
     * @return array<string, mixed>
     */
    public static function content(string $stage, array $report, array $state, array $text, array $cookies): array
    {
        return [
            'view' => Preferences::attributes(Preferences::of($cookies)),
            'share' => null,
            'stage' => $stage,
            'name' => $text['app.name'],
            'title' => $text['setup.' . $stage . '.title'],
            'text' => $text['setup.' . $stage . '.text'],
            'notice' => $state['notice'],
            'checks' => $stage === self::DONE || $stage === self::ALREADY
                ? null
                : self::checks($report, $text),
            'groups' => $stage === self::READY ? self::groups($state['form'], $state['problems'], $text) : null,
            'submitLabel' => $text['setup.submit'],
            'tokenField' => 'csrf_token',
            'token' => $state['token'],
            'configFile' => $state['configFile'],
            'configFileLabel' => $text['setup.done.file'],
        ];
    }

    /**
     * La tabella delle verifiche, con l'esito a parole.
     *
     * @param list<array{check: string, outcome: string, detail: string}> $report
     * @param array<string, string> $text
     * @return array{caption: string, captionHidden: bool, numeric: bool, columns: list<array{label: string, numeric: bool}>, rows: list<array{cells: list<string>, current: bool}>}
     */
    public static function checks(array $report, array $text): array
    {
        $rows = [];

        foreach ($report as $row) {
            $rows[] = [
                'cells' => [
                    Text::fill(
                        $text['setup.check.' . $row['check']],
                        ['version' => Environment::MINIMUM_PHP],
                    ),
                    $text['setup.outcome.' . $row['outcome']],
                    self::detail($row, $text),
                ],
                'current' => false,
            ];
        }

        return [
            'caption' => $text['setup.checks.caption'],
            'captionHidden' => false,
            'numeric' => false,
            'columns' => [
                ['label' => $text['setup.checks.column.check'], 'numeric' => false],
                ['label' => $text['setup.checks.column.outcome'], 'numeric' => false],
                ['label' => $text['setup.checks.column.detail'], 'numeric' => false],
            ],
            'rows' => $rows,
        ];
    }

    /**
     * Il dettaglio di una riga: la misura, oppure il motivo per cui manca.
     *
     * @param array{check: string, outcome: string, detail: string} $row
     * @param array<string, string> $text
     */
    private static function detail(array $row, array $text): string
    {
        if ($row['outcome'] === Environment::UNKNOWN) {
            return $text['setup.detail.' . $row['check']] ?? '';
        }

        if ($row['detail'] === '') {
            return '';
        }

        return $row['check'] === Environment::ARGON2_SPEED
            ? Text::fill($text['setup.detail.milliseconds'], ['number' => $row['detail']])
            : $row['detail'];
    }

    /**
     * I gruppi di campi, con i valori già scritti e il segno di quelli da correggere.
     *
     * @param array<string, string> $form
     * @param list<string> $problems
     * @param array<string, string> $text
     * @return list<array{title: string, fields: list<array<string, mixed>>}>
     */
    public static function groups(array $form, array $problems, array $text): array
    {
        $groups = [];

        $closing = self::GROUPS[array_key_last(self::GROUPS)]['fields'];
        $lastName = $closing[array_key_last($closing)]['name'];

        foreach (self::GROUPS as $group) {
            $fields = [];

            foreach ($group['fields'] as $field) {
                $name = $field['name'];
                $secret = in_array($name, Setup::SECRET_FIELDS, true);

                $fields[] = [
                    'id' => 'setup-' . str_replace('_', '-', $name),
                    'name' => $name,
                    'label' => $text['setup.field.' . $name . '.label'],
                    'type' => $field['type'],
                    'value' => $secret ? '' : (string) ($form[$name] ?? ''),
                    'hint' => $text['setup.field.' . $name . '.hint'],
                    'error' => in_array($name, $problems, true)
                        ? $text['setup.field.' . $name . '.problem']
                        : null,
                    'required' => !in_array($name, self::OPTIONAL_FIELDS, true),
                    'optional' => in_array($name, self::OPTIONAL_FIELDS, true) ? $text['field.optional'] : null,
                    'disabled' => false,
                    'autocomplete' => $field['autocomplete'],
                    'inputmode' => $field['inputmode'],
                    'enterkeyhint' => $field['type'] === 'textarea'
                        ? null
                        : ($name === $lastName ? Component::ENTER_LAST : Component::ENTER_NEXT),
                    'maxlength' => $field['maximum'],
                    'options' => [],

                    'verbatim' => in_array($name, ['code', 'db_host', 'db_name', 'db_user', 'schema_user', 'allowed_hosts'], true),
                ];
            }

            $groups[] = ['title' => $text[$group['title']], 'fields' => $fields];
        }

        return $groups;
    }
}
