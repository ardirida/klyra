<?php
declare(strict_types=1);

namespace Wf\Http;

use Closure;
use Wf\Core\Routes;
use Wf\Core\Sort;
use Wf\Core\ValidationError;
use Wf\View\Component;

/**
 * La forma di una vista di elenco: ordine, righe per volta, colonne visibili.
 *
 * Sta nell'indirizzo e non nella sessione, così si può mandare e il tasto indietro funziona.
 */
final class ListView
{
    /** Le righe per volta che un elenco offre. */
    public const ROW_CHOICES = [25, 50, 100];

    /** Il separatore delle colonne visibili nell'indirizzo. */
    public const COLUMNS_SHAPE = '/^[a-z]{1,20}(,[a-z]{1,20})*$/';

    /** @var array<string, string> i nomi con cui l'indirizzo chiede un ordinamento, e quelli del deposito */
    private readonly array $sortKeys;

    /** @var list<array{key: string, descending: bool}> l'ordinamento quando l'indirizzo tace */
    private readonly array $defaultSort;

    /** @var list<string> le colonne che si possono togliere, nell'ordine della tabella */
    private readonly array $hideable;

    /** @var list<string> quelle che si vedono quando l'indirizzo tace */
    private readonly array $defaultColumns;

    /** @var array<string, string> la chiave del testo di ciascuna colonna che si può togliere */
    private readonly array $columnLabels;

    /**
     * Riceve due funzioni invece della richiesta, per provarla con valori scritti a mano.
     *
     * @param Closure(string): ?string $query il valore di un nome nell'indirizzo, null se non c'è
     * @param Closure(string): string $text il testo di una chiave del catalogo
     * @param array{sortKeys: array<string, string>, defaultSort: list<array{key: string, descending: bool}>, hideable: list<string>, defaultColumns: list<string>, columnLabels: array<string, string>} $shape
     * @param Closure(list<array{key: string, descending: bool}>): bool $serves se il deposito regge una fila, con i suoi nomi
     */
    public function __construct(
        private readonly Closure $query,
        private readonly Closure $text,
        array $shape,
        private readonly Closure $serves,
    ) {
        $this->sortKeys = $shape['sortKeys'];
        $this->defaultSort = $shape['defaultSort'];
        $this->hideable = $shape['hideable'];
        $this->defaultColumns = $shape['defaultColumns'];
        $this->columnLabels = $shape['columnLabels'];
    }

    /**
     * Le tre cose che l'indirizzo chiede, lette e verificate.
     *
     * @return array{sort: list<array{key: string, descending: bool}>, rows: ?int, columns: ?list<string>}
     * @throws ValidationError se un valore non è fra quelli che l'elenco offre
     */
    public function read(): array
    {
        $sort = Sort::read(($this->query)(Routes::SORT), array_keys($this->sortKeys), $this->defaultSort);

        if (!($this->serves)($this->storeSort($sort))) {
            throw new ValidationError(['sort'], 'Ordinamento che nessun indice regge: ' . Sort::write($sort) . '.');
        }

        return [
            'sort' => $sort,
            'rows' => $this->rowsIn(($this->query)(Routes::ROWS)),
            'columns' => $this->columnsIn(($this->query)(Routes::COLUMNS)),
        ];
    }

    /**
     * L'ordinamento con i nomi del deposito.
     *
     * @param list<array{key: string, descending: bool}> $sort
     * @return list<array{key: string, descending: bool}>
     */
    public function storeSort(array $sort): array
    {
        $translated = [];

        foreach ($sort as $column) {
            $translated[] = ['key' => $this->sortKeys[$column['key']], 'descending' => $column['descending']];
        }

        return $translated;
    }

    /**
     * Le colonne visibili adesso, con i nomi dell'indirizzo.
     *
     * @param array{columns: ?list<string>} $view
     * @return list<string>
     */
    public function shown(array $view): array
    {
        return $view['columns'] ?? $this->defaultColumns;
    }

    /**
     * I pezzi di indirizzo della vista; i valori di partenza non si scrivono.
     *
     * @param array{sort: list<array{key: string, descending: bool}>, rows: ?int, columns: ?list<string>} $view
     * @return array<string, string>
     */
    public function query(array $view): array
    {
        $query = [];
        $sort = Sort::write($view['sort']);

        if ($sort !== Sort::write($this->defaultSort)) {
            $query[Routes::SORT] = $sort;
        }

        if ($view['rows'] !== null) {
            $query[Routes::ROWS] = (string) $view['rows'];
        }

        if ($view['columns'] !== null && $view['columns'] !== $this->defaultColumns) {
            $query[Routes::COLUMNS] = implode(',', $view['columns']);
        }

        return $query;
    }

    /**
     * Dove porta l'intestazione di una colonna che ordina, e il verso attuale e successivo.
     *
     * @param array{sort: list<array{key: string, descending: bool}>, rows: ?int, columns: ?list<string>} $view
     * @param Closure(array): string $path l'indirizzo della vista con la forma passata
     * @return array{path: string, descending: ?bool, next: string}
     */
    public function sortLink(array $view, string $key, bool $descendingFirst, Closure $path): array
    {
        $wanted = Sort::toggled($view['sort'], $key, $descendingFirst);

        if (!($this->serves)($this->storeSort($wanted))) {
            $wanted = [$wanted[0]];
        }

        return [
            'path' => $path(['sort' => $wanted] + $view),
            'descending' => $view['sort'] !== [] && $view['sort'][0]['key'] === $key ? $view['sort'][0]['descending'] : null,
            'next' => ($this->text)($wanted[0]['descending'] ? 'list.next.descending' : 'list.next.ascending'),
        ];
    }

    /**
     * Le colonne che ordinano, con l'indirizzo e il verso: servono sul telefono, senza intestazioni.
     *
     * @param array{sort: list<array{key: string, descending: bool}>, rows: ?int, columns: ?list<string>} $view
     * @param array<string, array{label: string, descendingFirst: bool}> $sortable le colonne che ordinano, con l'etichetta e il verso di partenza
     * @param Closure(array): string $path
     * @return list<array{label: string, path: string, current: bool, descending: ?bool}>
     */
    public function sortChoices(array $view, array $sortable, Closure $path): array
    {
        $choices = [];

        foreach ($sortable as $key => $column) {
            $link = $this->sortLink($view, $key, $column['descendingFirst'], $path);
            $choices[] = [
                'label' => $column['label'],
                'path' => $link['path'],
                'current' => $link['descending'] !== null,
                'descending' => $link['descending'],
            ];
        }

        return $choices;
    }

    /**
     * Le tre misure di pagina, con quella in vigore.
     *
     * @param array{sort: list<array{key: string, descending: bool}>, rows: ?int, columns: ?list<string>} $view
     * @param int $inForce quante righe la pagina porta davvero
     * @param Closure(array): string $path
     * @return list<array{label: string, path: string, current: bool}>
     */
    public function rowChoices(array $view, int $inForce, Closure $path): array
    {
        $choices = [];

        foreach (self::ROW_CHOICES as $rows) {
            $choices[] = [
                'label' => (string) $rows,
                'path' => $path(['rows' => $rows] + $view),
                'current' => $rows === $inForce,
            ];
        }

        return $choices;
    }

    /**
     * Le colonne che si possono togliere, con il loro indirizzo e lo stato. Togliere quella che ordina toglie l'ordinamento.
     *
     * @param array{sort: list<array{key: string, descending: bool}>, rows: ?int, columns: ?list<string>} $view
     * @param Closure(array): string $path
     * @return list<array{label: string, path: string, current: bool}>
     */
    public function columnChoices(array $view, Closure $path): array
    {
        $shown = $this->shown($view);
        $choices = [];

        foreach ($this->hideable as $name) {
            $visible = in_array($name, $shown, true);
            $next = array_values(array_filter(
                $this->hideable,
                static fn (string $other): bool => $other === $name ? !$visible : in_array($other, $shown, true),
            ));
            $sort = $view['sort'];

            if ($visible && isset($this->sortKeys[$name])) {
                $sort = array_values(array_filter(
                    $sort,
                    static fn (array $column): bool => $column['key'] !== $name,
                ));

                if ($sort === [] || !($this->serves)($this->storeSort($sort))) {
                    $sort = $this->defaultSort;
                }
            }

            $choices[] = [
                'label' => ($this->text)($this->columnLabels[$name]),
                'path' => $path(['columns' => $next, 'sort' => $sort] + $view),
                'current' => $visible,
            ];
        }

        return $choices;
    }

    /**
     * Le tre file che cambiano la vista, già rese: ordinamento, colonne, righe per volta.
     *
     * @param array{sort: list<array{key: string, descending: bool}>, rows: ?int, columns: ?list<string>} $view
     * @param array<string, array{label: string, descendingFirst: bool}> $sortable le colonne che ordinano, con l'etichetta e il verso di partenza
     * @param int $inForce quante righe la pagina porta davvero
     * @param Closure(array): string $path l'indirizzo della vista con la forma passata
     * @param string $prefix il pezzo che distingue i nomi delle tre file nella pagina
     */
    public function rows(array $view, array $sortable, int $inForce, Closure $path, string $prefix): string
    {
        $sorts = [];

        foreach ($this->sortChoices($view, $sortable, $path) as $choice) {
            $descending = $choice['descending'];
            $sorts[] = [
                'label' => $choice['label'],
                'path' => $choice['path'],
                'current' => $choice['current'],
                'mark' => $descending === null ? null : ($descending ? 'sort-down' : 'sort-up'),
                'markAfter' => true,
                'note' => $descending === null
                    ? null
                    : ($this->text)($descending ? 'list.order.descending' : 'list.order.ascending'),
            ];
        }

        $columns = [];

        foreach ($this->columnChoices($view, $path) as $choice) {
            $columns[] = [
                'label' => $choice['label'],
                'path' => $choice['path'],
                'current' => false,
                'mark' => $choice['current'] ? 'check' : null,
                'note' => ($this->text)($choice['current'] ? 'list.columns.shown' : 'list.columns.hidden'),
            ];
        }

        return Component::render(Component::FILTERS, [
            'name' => ($this->text)('list.sort.name'),
            'id' => $prefix . '-sort',
            'page' => false,
            'sort' => true,
            'choices' => $sorts,
        ]) . Component::render(Component::FILTERS, [
            'name' => ($this->text)('list.columns.name'),
            'id' => $prefix . '-columns',
            'page' => false,
            'sort' => false,
            'choices' => $columns,
        ]) . Component::render(Component::FILTERS, [
            'name' => ($this->text)('list.rows.name'),
            'id' => $prefix . '-rows',
            'page' => false,
            'sort' => false,
            'choices' => $this->rowChoices($view, $inForce, $path),
        ]);
    }

    /**
     * Le righe per volta, oppure null se l'indirizzo non le chiede.
     *
     * @throws ValidationError se il numero non è fra quelli offerti
     */
    private function rowsIn(?string $asked): ?int
    {
        if ($asked === null || $asked === '') {
            return null;
        }

        if (preg_match('/^[0-9]{1,3}$/', $asked) !== 1 || !in_array((int) $asked, self::ROW_CHOICES, true)) {
            throw new ValidationError(['rows'], 'Numero di righe per pagina fuori da quelli offerti: ' . $asked . '.');
        }

        return (int) $asked;
    }

    /**
     * Le colonne visibili, oppure null se l'indirizzo non le chiede.
     *
     * @return ?list<string>
     * @throws ValidationError se un nome non è di una colonna che si può togliere
     */
    private function columnsIn(?string $asked): ?array
    {
        if ($asked === null) {
            return null;
        }

        if (trim($asked) === '') {
            return [];
        }

        $wanted = [];

        foreach (explode(',', $asked) as $name) {
            $name = trim($name);

            if (!in_array($name, $this->hideable, true)) {
                throw new ValidationError(['columns'], 'Colonna che non si può scegliere: ' . $name . '.');
            }

            $wanted[$name] = true;
        }

        return array_values(array_filter($this->hideable, static fn (string $name): bool => isset($wanted[$name])));
    }
}
