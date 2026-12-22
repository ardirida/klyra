<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\Core\ForbiddenError;
use Wf\Core\Idempotency;
use Wf\Core\Response;
use Wf\Core\Routes;
use Wf\Domain\CalendarDate;
use Wf\Domain\SavedView;
use Wf\Security\Csrf;
use Wf\Security\Permissions;
use Wf\Security\RateLimit;
use Wf\View\Chart;
use Wf\View\Companion;
use Wf\View\Component;
use Wf\View\Tips;
use Wf\View\Conditions;
use Wf\View\Conflict;
use Wf\View\Continuity;
use Wf\View\Preferences;

/**
 * La libreria dei componenti, con ogni componente in tutti i suoi stati.
 *
 * Usa lo stesso codice del prodotto. Esiste solo con il marcatore di sviluppo acceso e per chi è entrato.
 */
final class Gallery
{
    /** Riceve il contesto della richiesta: da lì vengono sessione, preferenze e testi. */
    public function __construct(private readonly Context $context)
    {
    }

    /** La libreria dei componenti: ogni pezzo dell'interfaccia con i suoi stati. */
    public function show(): Response
    {
        $identity = $this->context->identity();

        if ($identity === null) {
            throw new ForbiddenError('Libreria dei componenti raggiunta senza identità.');
        }

        $preferences = $this->context->preferences();
        $chosen = Conditions::chosen(
            $this->context->query(Conditions::WIDTH),
            $this->context->query(Preferences::THEME),
            $this->context->query(Preferences::EFFECTS),
        );
        $painted = Conditions::preferences($preferences, $chosen);
        $this->context->streamHead($painted);

        return Response::html(Response::STATUS_OK, Response::view(__DIR__ . '/../View/gallery.php', [
            'view' => Preferences::attributes($painted),
            'colophon' => $this->context->colophon(),
            'title' => $this->context->text('library.title'),
            'name' => $this->context->text('app.name'),
            'share' => $this->context->share(),
            'navigation' => $this->context->navigation(),
            'intro' => $this->context->text('library.intro'),
            'classes' => Conditions::classes($chosen),
            'conditions' => $this->conditions($preferences, $chosen),
            'sections' => $this->sections(),
        ]));
    }

    /**
     * Le tre file di scelte in testa: larghezza, tema ed effetti.
     *
     * @param array<string, string> $preferences
     * @param array{width: string, theme: ?string, effects: ?string} $chosen
     * @return array{note: string, rows: list<string>}
     */
    private function conditions(array $preferences, array $chosen): array
    {
        $row = function (string $field, string $name, array $values, callable $label) use ($preferences, $chosen): string {
            $current = Conditions::current($preferences, $chosen, $field);
            $choices = [];

            foreach ($values as $value) {
                $choices[] = [
                    'label' => $label($value),
                    'path' => Conditions::path(Routes::COMPONENTS, $preferences, $chosen, $field, $value),
                    'current' => $value === $current,
                ];
            }

            return Component::render(Component::FILTERS, [
                'name' => $name,
                'id' => 'library-' . $field,
                'page' => false,
                'sort' => false,
                'choices' => $choices,
            ]);
        };

        return [
            'note' => $this->context->text('library.conditions.note'),
            'rows' => [
                $row(
                    Conditions::WIDTH,
                    $this->context->text('library.conditions.width'),
                    array_merge([Conditions::WIDTH_WINDOW], Conditions::widths()),
                    fn (string $value): string => $value === Conditions::WIDTH_WINDOW
                        ? $this->context->text('library.conditions.window')
                        : $this->context->text('library.conditions.pixels', ['width' => $value]),
                ),
                $row(
                    Preferences::THEME,
                    $this->context->text('view.theme.legend'),
                    Preferences::VALUES[Preferences::THEME],
                    fn (string $value): string => $this->context->text('view.theme.' . $value),
                ),
                $row(
                    Preferences::EFFECTS,
                    $this->context->text('view.effects.legend'),
                    Preferences::VALUES[Preferences::EFFECTS],
                    fn (string $value): string => $this->context->text('view.effects.' . $value),
                ),
            ],
        ];
    }

    /**
     * Le sezioni della libreria, una per componente, nell'ordine dell'inventario.
     *
     * @return list<array{name: string, title: string, note: string, samples: list<array{label: string, markup: string, widths?: bool}>}>
     */
    private function sections(): array
    {
        $samples = [
            Component::CARD => $this->cardSamples(),
            Component::TABLE => $this->tableSamples(),
            Component::FILTERS => $this->filtersSamples(),
            Component::APPLIED_FILTERS => $this->appliedSamples(),
            Component::SAVED_VIEWS => $this->savedViewsSamples(),
            Component::COMPANION => $this->companionSamples(),
            Component::CONFLICT => $this->conflictSamples(),
            Component::FIELD => $this->fieldSamples(),
            Component::FORM => $this->formSamples(),
            Component::MODAL => $this->modalSamples(),
            Component::TOAST => $this->toastSamples(),
            Component::EMPTY_STATE => $this->emptySamples(),
            Component::DENIED => $this->deniedSamples(),
            Component::SKELETON => $this->skeletonSamples(),
            Component::CHART => $this->chartSamples(),
            Component::GLOSSARY => $this->glossarySamples(),
            Component::ADVICE => $this->adviceSamples(),
        ];

        $sections = [];

        foreach (Component::NAMES as $name) {
            $sections[] = [
                'name' => $name,
                'title' => $this->context->text('library.' . $name . '.title'),
                'note' => $this->context->text('library.' . $name . '.note'),
                'samples' => $samples[$name],
            ];
        }

        return $sections;
    }

    /**
     * Le schede, a riposo e nei loro stati.
     *
     * @return list<array{label: string, markup: string}>
     */
    private function cardSamples(): array
    {
        return [
            [
                'label' => $this->context->text('library.state.rest'),
                'markup' => Component::render(Component::CARD, [
                    'title' => $this->context->text('library.sample.card.title'),
                    'level' => 3,
                    'hidden' => false,
                    'lead' => $this->context->text('library.sample.card.lead'),
                    'body' => '',
                    'note' => $this->context->text('library.sample.card.note'),
                    'action' => [
                        'label' => $this->context->text('library.sample.card.action'),
                        'path' => Routes::COMPONENTS,
                    ],
                ]),
            ],
            [
                'label' => $this->context->text('library.state.hidden_title'),
                'markup' => Component::render(Component::CARD, [
                    'title' => $this->context->text('library.sample.card.title'),
                    'level' => 3,
                    'hidden' => true,
                    'lead' => null,
                    'body' => Component::render(Component::SKELETON, [
                        'text' => $this->context->text('library.sample.skeleton.text'),
                        'rows' => 2,
                        'wide' => false,
                    ]),
                    'note' => null,
                    'action' => null,
                ]),
            ],
        ];
    }

    /**
     * Le tabelle, con testo, importi e la riga in evidenza.
     *
     * @return list<array{label: string, markup: string, widths?: bool}>
     */
    private function tableSamples(): array
    {
        $columns = [
            ['label' => $this->context->text('library.sample.table.column.name'), 'numeric' => false],
            ['label' => $this->context->text('library.sample.table.column.when'), 'numeric' => false],
            ['label' => $this->context->text('library.sample.table.column.amount'), 'numeric' => true],
        ];

        $rows = [
            ['cells' => [$this->context->text('library.sample.table.first'), $this->context->text('movements.when.day', ['day' => '1']), '820,00'], 'current' => false],
            ['cells' => [$this->context->text('library.sample.table.second'), $this->context->text('movements.when.day', ['day' => '5']), '54,50'], 'current' => true],
            ['cells' => [$this->context->text('library.sample.table.third'), $this->context->text('movements.when.dayMonth', ['day' => '12', 'month' => $this->context->text('month.6')]), '312,80'], 'current' => false],
        ];

        return [
            ...$this->tableStateSamples($columns, $rows),
            ...$this->tableLayoutSamples($columns, $rows),
        ];
    }

    /**
     * Le prime tre tabelle: a riposo, con colonne numeriche e con ordinamento.
     *
     * @param list<array{label: string, numeric: bool}> $columns
     * @param list<array{cells: list<string>, current: bool}> $rows
     * @return list<array{label: string, markup: string, widths?: bool}>
     */
    private function tableStateSamples(array $columns, array $rows): array
    {
        return [
            [
                'label' => $this->context->text('library.state.rest'),
                'markup' => Component::render(Component::TABLE, [
                    'caption' => $this->context->text('library.sample.table.caption'),
                    'captionHidden' => false,
                    'numeric' => false,
                    'columns' => $columns,
                    'rows' => $rows,
                ]),
            ],
            [
                'label' => $this->context->text('library.state.numeric'),
                'markup' => Component::render(Component::TABLE, [
                    'caption' => $this->context->text('library.sample.table.numeric'),
                    'captionHidden' => false,
                    'numeric' => true,
                    'columns' => $columns,
                    'rows' => $rows,
                ]),
            ],
            [
                'label' => $this->context->text('library.state.sorted'),
                'markup' => Component::render(Component::TABLE, [
                    'caption' => $this->context->text('library.sample.table.caption'),
                    'captionHidden' => false,
                    'numeric' => false,
                    'columns' => [
                        $columns[0] + ['sort' => ['path' => Routes::COMPONENTS, 'descending' => null, 'next' => $this->context->text('list.next.ascending')]],
                        $columns[1],
                        $columns[2] + ['sort' => ['path' => Routes::COMPONENTS, 'descending' => true, 'next' => $this->context->text('list.next.ascending')]],
                    ],
                    'rows' => $rows,
                    'footer' => [$this->context->text('library.sample.table.total'), '', $this->context->text('library.sample.table.sum')],
                ]),
            ],
        ];
    }

    /**
     * Le ultime due tabelle: ordine senza comando e due larghezze.
     *
     * @param list<array{label: string, numeric: bool}> $columns
     * @param list<array{cells: list<string>, current: bool}> $rows
     * @return list<array{label: string, markup: string, widths?: bool}>
     */
    private function tableLayoutSamples(array $columns, array $rows): array
    {
        return [
            [
                'label' => $this->context->text('library.state.ordered'),
                'markup' => Component::render(Component::TABLE, [
                    'caption' => $this->context->text('library.sample.table.caption'),
                    'captionHidden' => false,
                    'numeric' => false,
                    'columns' => [
                        $columns[0] + ['sort' => ['path' => null, 'descending' => false]],
                        $columns[1],
                        $columns[2],
                    ],
                    'rows' => $rows,
                ]),
            ],
            [
                'label' => $this->context->text('library.state.widths'),
                'widths' => true,
                'markup' => Component::render(Component::TABLE, [
                    'caption' => $this->context->text('library.sample.table.caption'),
                    'captionHidden' => false,
                    'numeric' => false,
                    'columns' => $columns,
                    'rows' => $rows,
                ]),
            ],
        ];
    }

    /**
     * I filtri attivi, con uno e con tre.
     *
     * @return list<array{label: string, markup: string}>
     */
    private function appliedSamples(): array
    {
        $render = fn (array $items): string => Component::render(Component::APPLIED_FILTERS, [
            'name' => $this->context->text('applied.name'),
            'id' => 'library-applied-' . count($items),
            'items' => $items,
            'remove' => $this->context->text('applied.remove'),
            'clear' => ['label' => $this->context->text('applied.clear'), 'path' => Routes::COMPONENTS],
        ]);

        return [
            [
                'label' => $this->context->text('library.state.applied.one'),
                'markup' => $render([
                    ['label' => $this->context->text('library.sample.applied.label'), 'path' => Routes::COMPONENTS],
                ]),
            ],
            [
                'label' => $this->context->text('library.state.applied.many'),
                'markup' => $render([
                    ['label' => $this->context->text('library.sample.applied.since'), 'path' => Routes::COMPONENTS],
                    ['label' => $this->context->text('library.sample.applied.until'), 'path' => Routes::COMPONENTS],
                    ['label' => $this->context->text('library.sample.applied.kind'), 'path' => Routes::COMPONENTS],
                ]),
            ],
        ];
    }

    /**
     * Le viste salvate: nessuna, tre, e il limite raggiunto.
     *
     * @return list<array{label: string, markup: string}>
     */
    private function savedViewsSamples(): array
    {
        $names = [
            $this->context->text('library.sample.saved-views.first'),
            $this->context->text('library.sample.saved-views.second'),
            $this->context->text('library.sample.saved-views.third'),
        ];
        $render = fn (string $state, array $views, bool $full): string => Component::render(Component::SAVED_VIEWS, [
            'id' => 'library-saved-views-' . $state,
            'name' => $this->context->text('views.name'),
            'views' => $views,
            'current' => $this->context->text('views.current'),
            'forget' => [
                'label' => $this->context->text('views.forget'),
                'path' => Routes::COMPONENTS,
                'field' => SavedViewForms::IDENTIFIER_FIELD,
            ],
            'save' => [
                'summary' => $this->context->text('views.save.summary'),
                'label' => $this->context->text('views.save.label'),
                'hint' => $this->context->text('views.save.hint'),
                'submit' => $this->context->text('views.save.submit'),
                'path' => Routes::COMPONENTS,
                'nameField' => SavedViewForms::NAME_FIELD,
                'nameMax' => SavedView::NAME_MAX,
                'full' => $full,
                'fullText' => $this->context->text('views.full'),
            ],
            'queryField' => SavedViewForms::QUERY_FIELD,
            'query' => '',
            'token' => $this->context->csrfToken(),
            'tokenField' => Csrf::FIELD,
            'notice' => null,
        ]);
        $three = [];

        foreach ($names as $index => $name) {
            $three[] = ['id' => $index + 1, 'name' => $name, 'path' => Routes::COMPONENTS, 'current' => $index === 1];
        }

        return [
            ['label' => $this->context->text('library.state.saved-views.none'), 'markup' => $render('none', [], false)],
            ['label' => $this->context->text('library.state.saved-views.some'), 'markup' => $render('some', $three, false)],
            ['label' => $this->context->text('library.state.saved-views.full'), 'markup' => $render('full', $three, true)],
        ];
    }

    /**
     * L'elenco accanto alla scheda in tre stati, visibile a ogni larghezza.
     *
     * @return list<array{label: string, markup: string}>
     */
    private function companionSamples(): array
    {
        $names = [
            $this->context->text('library.sample.companion.first'),
            $this->context->text('library.sample.companion.second'),
            $this->context->text('library.sample.companion.third'),
            $this->context->text('library.sample.companion.fourth'),
        ];
        $render = function (string $state, int $first, ?array $rest) use ($names): string {
            $rows = [];

            foreach ($names as $index => $name) {
                $rows[] = [
                    'id' => $first + $index,
                    'name' => $name,
                    'value' => $this->context->amount(120000 * ($index + 1), 'EUR'),
                    'path' => Routes::COMPONENTS,
                ];
            }

            return Companion::panel(
                [
                    'id' => 'library-companion-' . $state,
                    'title' => $this->context->text('accounts.title'),
                    'subject' => Continuity::ACCOUNT,
                ],
                $rows,
                $first + 1,
                $rest,
                $this->context->text('companion.empty'),
            );
        };

        return [
            ['label' => $this->context->text('library.state.companion.some'), 'markup' => $render('some', 1, null)],
            [
                'label' => $this->context->text('library.state.companion.rest'),
                'markup' => $render('rest', 11, ['label' => $this->context->text('companion.rest'), 'path' => Routes::COMPONENTS]),
            ],
            [
                'label' => $this->context->text('library.state.companion.empty'),
                'markup' => Companion::panel(['id' => 'library-companion-empty', 'title' => $this->context->text('accounts.title'), 'subject' => Continuity::ACCOUNT], [], 0, null, $this->context->text('companion.empty')),
            ],
        ];
    }

    /**
     * Il conflitto di scrittura, con tre campi diversi e con nessuno.
     *
     * @return list<array{label: string, markup: string}>
     */
    private function conflictSamples(): array
    {
        $texts = [
            'title' => $this->context->text('conflict.title'),
            'lead' => $this->context->text('conflict.lead'),
            'agreed' => $this->context->text('conflict.agreed'),
            'theirs' => $this->context->text('conflict.theirs'),
            'mine' => $this->context->text('conflict.mine'),
            'note' => $this->context->text('conflict.note'),
            'reopen' => $this->context->text('conflict.reopen'),
            'path' => Routes::COMPONENTS,
        ];
        $fields = [
            [Component::FIELD, ['name' => 'name', 'label' => $this->context->text('accounts.field.name.label'), 'options' => [], 'inputmode' => null]],
            [Component::FIELD, ['name' => 'liquidity', 'label' => $this->context->text('accounts.field.liquidity.label'), 'options' => [
                ['value' => 'available', 'label' => $this->context->text('accounts.liquidity.available')],
                ['value' => 'locked', 'label' => $this->context->text('accounts.liquidity.locked')],
            ], 'inputmode' => null]],
            [Component::FIELD, ['name' => 'balance', 'label' => $this->context->text('accounts.field.balance.label'), 'options' => [], 'inputmode' => 'decimal']],
        ];
        $written = [
            'name' => $this->context->text('library.sample.conflict.mine'),
            'liquidity' => 'locked',
            'balance' => '1234,56',
        ];
        $current = [
            'name' => $this->context->text('library.sample.conflict.theirs'),
            'liquidity' => 'available',
            'balance' => '2.000,00',
        ];

        return [
            [
                'label' => $this->context->text('library.state.conflict.some'),
                'markup' => Conflict::block('library-conflict-some', Conflict::differences($fields, $written, $current, $this->context->text('conflict.blank')), $texts, false),
            ],
            [
                'label' => $this->context->text('library.state.conflict.agreed'),
                'markup' => Conflict::block('library-conflict-agreed', [], $texts, false),
            ],
        ];
    }

    /**
     * La fila di scelte nei suoi quattro stati.
     *
     * @return list<array{label: string, markup: string}>
     */
    private function filtersSamples(): array
    {
        return [
            [
                'label' => $this->context->text('library.state.filters.plain'),
                'markup' => Component::render(Component::FILTERS, [
                    'name' => null,
                    'id' => null,
                    'page' => true,
                    'sort' => false,
                    'choices' => [
                        ['label' => $this->context->text('library.sample.filters.active'), 'path' => Routes::COMPONENTS, 'current' => true],
                        ['label' => $this->context->text('library.sample.filters.paused'), 'path' => Routes::COMPONENTS, 'current' => false],
                    ],
                ]),
            ],
            [
                'label' => $this->context->text('library.state.filters.sort'),
                'markup' => Component::render(Component::FILTERS, [
                    'name' => $this->context->text('list.sort.name'),
                    'id' => 'library-sort',
                    'page' => false,
                    'sort' => false,
                    'choices' => [
                        [
                            'label' => $this->context->text('library.sample.filters.amount'),
                            'path' => Routes::COMPONENTS,
                            'current' => true,
                            'mark' => 'sort-down',
                            'markAfter' => true,
                            'note' => $this->context->text('list.order.descending'),
                        ],
                        ['label' => $this->context->text('library.sample.filters.share'), 'path' => Routes::COMPONENTS, 'current' => false],
                    ],
                ]),
            ],
            ...$this->layoutFiltersSamples(),
        ];
    }

    /**
     * Le file della vista per colonne e righe per pagina.
     *
     * @return list<array{label: string, markup: string}>
     */
    private function layoutFiltersSamples(): array
    {
        return [
            [
                'label' => $this->context->text('library.state.filters.columns'),
                'markup' => Component::render(Component::FILTERS, [
                    'name' => $this->context->text('list.columns.name'),
                    'id' => 'library-columns',
                    'page' => false,
                    'sort' => false,
                    'choices' => [
                        ['label' => $this->context->text('library.sample.filters.category'), 'path' => Routes::COMPONENTS, 'current' => true, 'mark' => 'check'],
                        ['label' => $this->context->text('library.sample.filters.when'), 'path' => Routes::COMPONENTS, 'current' => false],
                        ['label' => $this->context->text('library.sample.filters.share'), 'path' => Routes::COMPONENTS, 'current' => true, 'mark' => 'check'],
                    ],
                ]),
            ],
            [
                'label' => $this->context->text('library.state.filters.rows'),
                'markup' => Component::render(Component::FILTERS, [
                    'name' => $this->context->text('list.rows.name'),
                    'id' => 'library-rows',
                    'page' => false,
                    'sort' => false,
                    'choices' => array_map(
                        fn (int $rows): array => ['label' => (string) $rows, 'path' => Routes::COMPONENTS, 'current' => $rows === ListView::ROW_CHOICES[1]],
                        ListView::ROW_CHOICES,
                    ),
                ]),
            ],
        ];
    }

    /**
     * I campi di un modulo: a riposo, sbagliato, spento, facoltativo.
     *
     * @return list<array{label: string, markup: string}>
     */
    private function fieldSamples(): array
    {
        $base = [
            'id' => 'library-amount',
            'name' => 'amount',
            'label' => $this->context->text('library.sample.field.label'),
            'type' => 'text',
            'value' => '820,00',
            'hint' => $this->context->text('library.sample.field.hint'),
            'error' => null,
            'required' => true,
            'disabled' => false,
            'autocomplete' => null,
            'inputmode' => 'decimal',
            'maxlength' => 12,
            'options' => [],
        ];

        return [
            ...$this->textFieldSamples($base),
            ...$this->shapedFieldSamples($base),
            ...$this->choiceFieldSamples(),
        ];
    }

    /**
     * Il campo di testo a riposo, sbagliato e facoltativo.
     *
     * @param array<string, mixed> $base
     * @return list<array{label: string, markup: string}>
     */
    private function textFieldSamples(array $base): array
    {
        return [
            [
                'label' => $this->context->text('library.state.rest'),
                'markup' => Component::render(Component::FIELD, $base),
            ],
            [
                'label' => $this->context->text('library.state.invalid'),
                'markup' => Component::render(Component::FIELD, array_merge($base, [
                    'id' => 'library-amount-invalid',
                    'error' => $this->context->text('library.sample.field.error'),
                ])),
            ],
            [
                'label' => $this->context->text('library.state.optional'),
                'markup' => Component::render(Component::FIELD, array_merge($base, [
                    'id' => 'library-note',
                    'name' => 'note',
                    'label' => $this->context->text('library.sample.note.label'),
                    'value' => '',
                    'hint' => $this->context->text('library.sample.note.hint'),
                    'required' => false,
                    'optional' => $this->context->text('field.optional'),
                    'inputmode' => null,
                    'maxlength' => 60,
                ])),
            ],
        ];
    }

    /**
     * Lo stesso campo come data e spento.
     *
     * @param array<string, mixed> $base
     * @return list<array{label: string, markup: string}>
     */
    private function shapedFieldSamples(array $base): array
    {
        return [
            [
                'label' => $this->context->text('library.state.date'),
                'markup' => Component::render(Component::FIELD, array_merge($base, [
                    'id' => 'library-date',
                    'name' => 'date',
                    'label' => $this->context->text('library.sample.date.label'),
                    'type' => 'date',
                    'value' => '2026-03-01',
                    'hint' => $this->context->text('library.sample.date.hint'),
                    'inputmode' => null,
                    'maxlength' => CalendarDate::LENGTH,
                ])),
            ],
            [
                'label' => $this->context->text('library.state.disabled'),
                'markup' => Component::render(Component::FIELD, array_merge($base, [
                    'id' => 'library-amount-disabled',
                    'disabled' => true,
                ])),
            ],
        ];
    }

    /**
     * La scelta da un elenco e la casella.
     *
     * @return list<array{label: string, markup: string}>
     */
    private function choiceFieldSamples(): array
    {
        return [
            [
                'label' => $this->context->text('library.state.choice'),
                'markup' => Component::render(Component::FIELD, [
                    'id' => 'library-period',
                    'name' => 'period',
                    'label' => $this->context->text('library.sample.select.label'),
                    'type' => 'select',
                    'value' => 'monthly',
                    'hint' => null,
                    'error' => null,
                    'required' => false,
                    'disabled' => false,
                    'autocomplete' => null,
                    'inputmode' => null,
                    'maxlength' => null,
                    'options' => [
                        ['value' => 'monthly', 'label' => $this->context->text('library.sample.select.monthly')],
                        ['value' => 'yearly', 'label' => $this->context->text('library.sample.select.yearly')],
                    ],
                ]),
            ],
            [
                'label' => $this->context->text('library.state.checkbox'),
                'markup' => Component::render(Component::FIELD, [
                    'id' => 'library-liquid',
                    'name' => 'liquid',
                    'label' => $this->context->text('library.sample.checkbox.label'),
                    'type' => 'checkbox',
                    'value' => 'yes',
                    'hint' => $this->context->text('library.sample.checkbox.hint'),
                    'error' => null,
                    'required' => false,
                    'disabled' => false,
                    'autocomplete' => null,
                    'inputmode' => null,
                    'maxlength' => null,
                    'options' => [],
                ]),
            ],
        ];
    }

    /**
     * I moduli interi, con il pulsante e le sue varianti.
     *
     * @return list<array{label: string, markup: string}>
     */
    private function formSamples(): array
    {
        $base = [
            'id' => 'library-form',
            'action' => Routes::COMPONENTS,
            'token' => $this->context->csrfToken(),
            'tokenField' => Csrf::FIELD,
            'operation' => Idempotency::newKey(),
            'operationField' => Idempotency::FIELD,
            'summary' => null,
            'hidden' => [],
            'fields' => $this->formField('library-form'),
            'submit' => $this->context->text('library.sample.form.submit'),
            'submitting' => $this->context->text('library.sample.form.submitting'),
            'secondary' => [
                'label' => $this->context->text('library.sample.form.secondary'),
                'path' => Routes::COMPONENTS,
            ],
            'danger' => false,
            'guard' => true,
            'live' => null,
        ];

        return [
            [
                'label' => $this->context->text('library.state.rest'),
                'markup' => Component::render(Component::FORM, $base),
            ],
            [
                'label' => $this->context->text('library.state.summary'),
                'markup' => Component::render(Component::FORM, array_merge($base, [
                    'id' => 'library-form-invalid',
                    'fields' => $this->formField('library-form-invalid'),
                    'summary' => [
                        'title' => $this->context->text('library.sample.form.summary'),
                        'items' => [
                            ['field' => 'library-form-invalid-name', 'message' => $this->context->text('library.sample.form.error.name')],
                            ['field' => 'library-amount', 'message' => $this->context->text('library.sample.form.error.amount')],
                            ['field' => 'library-period', 'message' => $this->context->text('library.sample.form.error.period')],
                        ],
                    ],
                ])),
            ],
        ];
    }

    /** Il campo del nome di un esemplare, con l'identificativo che parte dal prefisso. */
    private function formField(string $prefix): string
    {
        return Component::render(Component::FIELD, [
            'id' => $prefix . '-name',
            'name' => 'name',
            'label' => $this->context->text('library.sample.form.name'),
            'type' => 'text',
            'value' => '',
            'hint' => null,
            'error' => null,
            'required' => true,
            'disabled' => false,
            'autocomplete' => null,
            'inputmode' => null,
            'maxlength' => 60,
            'options' => [],
        ]);
    }

    /**
     * Le finestre di conferma.
     *
     * @return list<array{label: string, markup: string}>
     */
    private function modalSamples(): array
    {
        return [
            [
                'label' => $this->context->text('library.state.confirm'),
                'markup' => Component::render(Component::MODAL, [
                    'id' => 'library-modal',
                    'title' => $this->context->text('library.sample.modal.title'),
                    'text' => $this->context->text('library.sample.modal.text'),
                    'body' => '',
                    'cancel' => $this->context->text('library.sample.modal.cancel'),
                    'handle' => [
                        'expand' => $this->context->text('modal.sheet.expand'),
                        'shrink' => $this->context->text('modal.sheet.shrink'),
                        'close' => $this->context->text('modal.sheet.close'),
                    ],
                    'confirm' => [
                        'label' => $this->context->text('library.sample.modal.confirm'),
                        'form' => 'library-form',
                        'danger' => true,
                    ],
                    'opener' => [
                        'label' => $this->context->text('library.sample.modal.open'),
                        'danger' => false,
                    ],
                ]),
            ],
        ];
    }

    /**
     * Gli avvisi di esito, uno per tono.
     *
     * @return list<array{label: string, markup: string}>
     */
    private function toastSamples(): array
    {
        $tones = [
            [Component::TONE_SUCCESS, 'library.sample.toast.success.title', 'library.sample.toast.success.text', true],
            [Component::TONE_DANGER, 'library.sample.toast.danger.title', 'library.sample.toast.danger.text', false],
            [Component::TONE_WARNING, 'library.sample.toast.warning.title', 'library.sample.toast.warning.text', false],
            [Component::TONE_INFO, 'library.sample.toast.info.title', 'library.sample.toast.info.text', false],
        ];

        $samples = [];

        foreach ($tones as [$tone, $title, $text, $transient]) {
            $samples[] = [
                'label' => $this->context->text('library.state.tone.' . $tone),
                'markup' => Component::render(Component::TOAST, [
                    'id' => null,
                    'tone' => $tone,
                    'title' => $this->context->text($title),
                    'text' => $this->context->text($text),
                    'dismissible' => true,
                    'transient' => $transient,
                    'close' => $this->context->text('toast.close'),
                    'action' => null,
                ]),
            ];
        }

        $samples[] = $this->actionToastSample();

        $samples[] = $this->countdownToastSample();

        return $samples;
    }

    /**
     * Il messaggio con il collegamento sotto il testo.
     *
     * @return array{label: string, markup: string}
     */
    private function actionToastSample(): array
    {
        return [
            'label' => $this->context->text('library.state.toast.action'),
            'markup' => Component::render(Component::TOAST, [
                'id' => null,
                'tone' => Component::TONE_WARNING,
                'title' => $this->context->text('library.sample.toast.warning.title'),
                'text' => $this->context->text('library.sample.toast.action.text'),
                'dismissible' => true,
                'transient' => false,
                'close' => $this->context->text('toast.close'),
                'action' => [
                    'label' => $this->context->text('library.sample.toast.action.label'),
                    'path' => Routes::COMPONENTS,
                ],
            ]),
        ];
    }

    /**
     * Il messaggio che dichiara un'attesa.
     *
     * @return array{label: string, markup: string}
     */
    private function countdownToastSample(): array
    {
        return [
            'label' => $this->context->text('library.state.toast.countdown'),
            'markup' => Component::render(Component::TOAST, [
                'id' => null,
                'tone' => Component::TONE_DANGER,
                'title' => $this->context->text('library.sample.toast.danger.title'),
                'text' => $this->context->text('library.sample.toast.countdown.text'),
                'countdown' => Countdown::declare($this->context, RateLimit::BLOCK_SECONDS, Routes::COMPONENTS),
                'dismissible' => true,
                'transient' => false,
                'close' => $this->context->text('toast.close'),
                'action' => null,
            ]),
        ];
    }

    /**
     * L'aiuto contestuale chiuso, con un termine vero del glossario.
     *
     * @return list<array{label: string, markup: string}>
     */
    private function glossarySamples(): array
    {
        return [
            [
                'label' => $this->context->text('library.state.glossary.closed'),
                'markup' => Component::render(...$this->context->glossary('runway')),
            ],
        ];
    }

    /**
     * Il consiglio della settimana come lo porta la scheda di una spesa per la casa.
     *
     * @return list<array{label: string, markup: string}>
     */
    private function adviceSamples(): array
    {
        return [
            [
                'label' => $this->context->text('library.sample.advice'),
                'markup' => $this->context->advice(Tips::areaOf('home')),
            ],
        ];
    }

    /**
     * Il comando non concesso, con le parole vere di una schermata.
     *
     * @return list<array{label: string, markup: string}>
     */
    private function deniedSamples(): array
    {
        return [
            [
                'label' => $this->context->text('library.state.rest'),
                'markup' => Component::render(Component::DENIED, [
                    'label' => $this->context->text('library.sample.denied.label'),
                    'level' => 3,
                    'text' => $this->context->text('denied.text', [
                        'holders' => $this->context->text('denied.holder.' . Permissions::OWNER),
                    ]),
                    'ask' => [
                        'label' => $this->context->text('denied.ask'),
                        'path' => Routes::MEMBERS,
                    ],
                ]),
            ],
        ];
    }

    /**
     * Le schermate vuote: perché non c'è ancora niente, o perché un filtro non trova niente.
     *
     * @return list<array{label: string, markup: string}>
     */
    private function emptySamples(): array
    {
        return [
            [
                'label' => $this->context->text('library.state.empty.absolute'),
                'markup' => Component::render(Component::EMPTY_STATE, [
                    'filtered' => false,
                    'title' => $this->context->text('library.sample.empty.absolute.title'),
                    'text' => $this->context->text('library.sample.empty.absolute.text'),
                    'action' => [
                        'label' => $this->context->text('library.sample.empty.absolute.action'),
                        'path' => Routes::COMPONENTS,
                    ],
                ]),
            ],
            [
                'label' => $this->context->text('library.state.empty.filtered'),
                'markup' => Component::render(Component::EMPTY_STATE, [
                    'filtered' => true,
                    'title' => $this->context->text('library.sample.empty.filtered.title'),
                    'text' => $this->context->text('library.sample.empty.filtered.text'),
                    'action' => [
                        'label' => $this->context->text('library.sample.empty.filtered.action'),
                        'path' => Routes::COMPONENTS,
                    ],
                ]),
            ],
        ];
    }

    /**
     * Le sagome che tengono il posto mentre i dati arrivano.
     *
     * @return list<array{label: string, markup: string}>
     */
    private function skeletonSamples(): array
    {
        return [
            [
                'label' => $this->context->text('library.state.loading'),
                'markup' => Component::render(Component::SKELETON, [
                    'text' => $this->context->text('library.sample.skeleton.text'),
                    'rows' => 3,
                    'wide' => false,
                ]),
            ],
            [
                'label' => $this->context->text('library.state.loading.wide'),
                'markup' => Component::render(Component::SKELETON, [
                    'text' => $this->context->text('library.sample.skeleton.wide'),
                    'rows' => 2,
                    'wide' => true,
                ]),
            ],
        ];
    }

    /**
     * Lo stato vuoto di un esempio di grafico, assoluto o da filtro.
     *
     * @return array{filtered: bool, title: string, text: string}
     */
    private function emptyChart(bool $filtered = false): array
    {
        $key = $filtered ? 'filtered' : 'absolute';

        return [
            'filtered' => $filtered,
            'title' => $this->context->text('library.sample.chart.empty.' . $key . '.title'),
            'text' => $this->context->text('library.sample.chart.empty.' . $key . '.text'),
            'action' => ['label' => $this->context->text('library.sample.chart.empty.action'), 'path' => Routes::COMPONENTS],
        ];
    }

    /**
     * Gli esempi del grafico, con numeri nella scala dei dati veri.
     *
     * @return list<array{label: string, markup: string}>
     */
    private function chartSamples(): array
    {
        $months = array_map(fn (int $number): string => $this->context->text('month.' . $number), range(1, 12));

        $line = $this->lineChart($months);

        return [
            ...$this->lineChartSamples($line),
            ...$this->flowChartSamples($months),
            ...$this->shareChartSamples(),
            ...$this->edgeChartSamples($line, $months),
        ];
    }

    /**
     * La spezzata di un andamento su dodici mesi, base degli altri esempi.
     *
     * @param list<string> $months
     * @return array<string, mixed>
     */
    private function lineChart(array $months): array
    {
        return [
            'name' => 'library-wealth',
            'shape' => Chart::LINE,
            'caption' => $this->context->text('library.sample.chart.line.caption'),
            'captionHidden' => false,
            'summary' => $this->context->text('chart.summary.line'),
            'note' => $this->context->text('library.sample.chart.line.note'),
            'decimals' => 2,
            'unit' => 'euro',
            'labels' => $months,
            'series' => [
                [
                    'label' => $this->context->text('library.sample.chart.line.series'),
                    'slot' => 1,
                    'values' => [1284000, 1319500, 1298000, 1372000, 1425500, 1401000, 1468000, 1512500, 1497000, 1563000, 1618500, 1690000],
                ],
            ],
            'pending' => false,
            'pendingText' => '',
            'empty' => $this->emptyChart(),
            'guessLabel' => $this->context->text('chart.legend.guess'),
            'readLabel' => $this->context->text('chart.read.legend'),
            'dataLabel' => $this->context->text('chart.data.show'),
            'periodColumn' => $this->context->text('library.sample.chart.line.period'),
            'shareColumn' => $this->context->text('chart.column.share'),
        ];
    }

    /**
     * La spezzata da sola, con una soglia e con la parte stimata.
     *
     * @param array<string, mixed> $line
     * @return list<array{label: string, markup: string}>
     */
    private function lineChartSamples(array $line): array
    {
        return [
            [
                'label' => $this->context->text('library.state.chart.line'),
                'markup' => Component::render(Component::CHART, $line),
            ],
            [
                'label' => $this->context->text('library.state.chart.threshold'),
                'markup' => Component::render(Component::CHART, [
                    'name' => 'library-threshold',
                    'caption' => $this->context->text('library.sample.chart.threshold.caption'),
                    'note' => $this->context->text('library.sample.chart.threshold.note'),

                    'thresholds' => [[
                        'label' => $this->context->text('library.sample.chart.threshold.label'),
                        'value' => 1600000,
                    ]],
                    'aboveText' => $this->context->text('chart.threshold.above'),
                    'belowText' => $this->context->text('chart.threshold.below'),
                ] + $line),
            ],
            [
                'label' => $this->context->text('library.state.chart.guess'),
                'markup' => Component::render(Component::CHART, [
                    'name' => 'library-forecast',
                    'caption' => $this->context->text('library.sample.chart.guess.caption'),
                    'note' => $this->context->text('library.sample.chart.guess.note'),
                    'series' => [
                        [
                            'label' => $this->context->text('library.sample.chart.line.series'),
                            'slot' => 1,
                            'values' => $line['series'][0]['values'],

                            'observed' => 8,
                        ],
                    ],
                ] + $line),
            ],
        ];
    }

    /**
     * Le barre di entrate e uscite di sei mesi.
     *
     * @param list<string> $months
     * @return list<array{label: string, markup: string}>
     */
    private function flowChartSamples(array $months): array
    {
        return [
            [
                'label' => $this->context->text('library.state.chart.bars'),
                'markup' => Component::render(Component::CHART, [
                    'name' => 'library-flows',
                    'shape' => Chart::BARS,
                    'caption' => $this->context->text('library.sample.chart.bars.caption'),
                    'captionHidden' => false,
                    'summary' => $this->context->text('chart.summary.bars'),
                    'note' => $this->context->text('library.sample.chart.bars.note'),
                    'decimals' => 2,
                    'unit' => 'euro',
                    'labels' => array_slice($months, 0, 6),
                    'series' => [
                        [
                            'label' => $this->context->text('library.sample.chart.bars.income'),
                            'slot' => 3,
                            'values' => [248000, 248000, 248000, 271500, 248000, 248000],
                        ],
                        [
                            'label' => $this->context->text('library.sample.chart.bars.expense'),
                            'slot' => 4,
                            'values' => [192500, 217000, 184000, 203500, 231000, 176500],
                        ],
                    ],
                    'pending' => false,
                    'pendingText' => '',
                    'empty' => $this->emptyChart(),
                    'guessLabel' => $this->context->text('chart.legend.guess'),
                    'readLabel' => $this->context->text('chart.read.legend'),
                    'dataLabel' => $this->context->text('chart.data.show'),
                    'periodColumn' => $this->context->text('chart.column.period'),
                    'shareColumn' => $this->context->text('chart.column.share'),
                ]),
            ],
        ];
    }

    /**
     * L'anello di una ripartizione in tre voci.
     *
     * @return list<array{label: string, markup: string}>
     */
    private function shareChartSamples(): array
    {
        return [
            [
                'label' => $this->context->text('library.state.chart.donut'),
                'markup' => Component::render(Component::CHART, [
                    'name' => 'library-buckets',
                    'shape' => Chart::DONUT,
                    'caption' => $this->context->text('library.sample.chart.donut.caption'),
                    'captionHidden' => false,
                    'summary' => $this->context->text('chart.summary.donut'),
                    'note' => $this->context->text('library.sample.chart.donut.note'),
                    'decimals' => 2,
                    'unit' => 'euro',
                    'labels' => [
                        $this->context->text('library.sample.chart.donut.needs'),
                        $this->context->text('library.sample.chart.donut.wants'),
                        $this->context->text('library.sample.chart.donut.savings'),
                    ],
                    'series' => [
                        [
                            'label' => $this->context->text('library.sample.chart.donut.series'),
                            'slot' => 1,
                            'values' => [128400, 71600, 48000],
                        ],
                    ],
                    'pending' => false,
                    'pendingText' => '',
                    'empty' => $this->emptyChart(),
                    'guessLabel' => $this->context->text('chart.legend.guess'),
                    'readLabel' => $this->context->text('chart.read.legend'),
                    'dataLabel' => $this->context->text('chart.data.show'),
                    'periodColumn' => $this->context->text('chart.column.item'),
                    'shareColumn' => $this->context->text('chart.column.share'),
                ]),
            ],
        ];
    }

    /**
     * I casi al margine: un punto solo, l'attesa e i due vuoti.
     *
     * @param array<string, mixed> $line
     * @param list<string> $months
     * @return list<array{label: string, markup: string}>
     */
    private function edgeChartSamples(array $line, array $months): array
    {
        return [
            [
                'label' => $this->context->text('library.state.chart.single'),
                'markup' => Component::render(Component::CHART, [
                    'name' => 'library-single',
                    'caption' => $this->context->text('library.sample.chart.single.caption'),
                    'note' => $this->context->text('library.sample.chart.single.note'),
                    'labels' => [$months[0]],
                    'series' => [
                        [
                            'label' => $this->context->text('library.sample.chart.line.series'),
                            'slot' => 1,
                            'values' => [$line['series'][0]['values'][0]],
                        ],
                    ],
                ] + $line),
            ],
            [
                'label' => $this->context->text('library.state.chart.pending'),
                'markup' => Component::render(Component::CHART, [
                    'pending' => true,
                    'pendingText' => $this->context->text('library.sample.chart.pending'),
                ] + $line),
            ],
            [
                'label' => $this->context->text('library.state.chart.empty'),
                'markup' => Component::render(Component::CHART, [
                    'name' => 'library-empty',
                    'caption' => $this->context->text('library.sample.chart.empty.absolute.title'),
                    'labels' => [],
                    'series' => [],
                ] + $line),
            ],
            [
                'label' => $this->context->text('library.state.chart.empty.filtered'),
                'markup' => Component::render(Component::CHART, [
                    'name' => 'library-empty-filtered',
                    'caption' => $this->context->text('library.sample.chart.empty.filtered.title'),
                    'labels' => [],
                    'series' => [],
                    'empty' => $this->emptyChart(true),
                ] + $line),
            ],
        ];
    }
}
