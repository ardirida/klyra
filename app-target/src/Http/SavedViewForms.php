<?php
declare(strict_types=1);

namespace Wf\Http;

use Closure;
use Wf\Core\ForbiddenError;
use Wf\Core\Routes;
use Wf\Core\ValidationError;
use Wf\Data\SavedViews;
use Wf\Domain\SavedView;
use Wf\Security\Csrf;
use Wf\View\Component;

/**
 * Le viste salvate di un elenco: la fila che le riapre, il modulo che ne salva una e i due invii.
 *
 * La stringa inviata si rilegge e si riscrive come la compone l'elenco: si conserva solo ciò che sa riaprire.
 */
final class SavedViewForms
{
    /** I campi dei due invii. */
    public const NAME_FIELD = 'name';
    public const QUERY_FIELD = 'query';
    public const IDENTIFIER_FIELD = 'view';

    /** Gli eventi dei due gesti nel registro delle azioni. */
    public const SAVE_EVENT = 'view.save';
    public const FORGET_EVENT = 'view.forget';

    /**
     * Riceve la schermata a cui le viste appartengono, il suo elenco e chi mette i filtri in una forma sola.
     *
     * @param Closure(Closure(string): ?string): string $canonical l'indirizzo della vista come lo compone l'elenco
     */
    public function __construct(
        private readonly Context $context,
        private readonly string $screen,
        private readonly string $listPath,
        private readonly Closure $canonical,
    ) {
    }

    /** La fila delle viste salvate e il modulo per salvare quella di adesso. */
    public function panel(string $currentPath, ?string $notice): string
    {
        $store = $this->store();
        $views = [];
        $currentQuery = SavedView::queryOf($currentPath);

        foreach ($store->forScreen($this->screen) as $view) {
            $views[] = [
                'id' => $view['id'],
                'name' => $view['name'],
                'path' => SavedView::pathOf($this->listPath, $view['query']),
                'current' => $view['query'] === $currentQuery,
            ];
        }

        return Component::render(Component::SAVED_VIEWS, [
            'id' => 'saved-views-' . $this->screen,
            'name' => $this->context->text('views.name'),
            'views' => $views,
            'current' => $this->context->text('views.current'),
            'forget' => [
                'label' => $this->context->text('views.forget'),
                'path' => $this->listPath . Routes::VIEW_FORGET_SUFFIX,
                'field' => self::IDENTIFIER_FIELD,
            ],
            'save' => [
                'summary' => $this->context->text('views.save.summary'),
                'label' => $this->context->text('views.save.label'),
                'hint' => $this->context->text('views.save.hint'),
                'submit' => $this->context->text('views.save.submit'),
                'path' => $this->listPath . Routes::VIEW_SAVE_SUFFIX,
                'nameField' => self::NAME_FIELD,
                'nameMax' => SavedView::NAME_MAX,
                'full' => count($views) >= SavedView::PER_SCREEN_MAX,
                'fullText' => $this->context->text('views.full'),
                'invalid' => $notice !== null && str_contains($notice, htmlspecialchars($this->context->text('views.unnamed'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')),
            ],
            'queryField' => self::QUERY_FIELD,
            'query' => $currentQuery,
            'token' => $this->context->csrfToken(),
            'tokenField' => Csrf::FIELD,
            'notice' => $notice,
        ]);
    }

    /**
     * Salva la vista di adesso con un nome. Restituisce l'esito: il registro lo scrive il controller.
     *
     * @return array{event: string, denied: bool, repeated: bool, id: ?int, detail: string, back: string}
     */
    public function save(): array
    {
        $name = SavedView::tidy($this->context->form(self::NAME_FIELD) ?? '');
        $query = $this->readQuery();
        $store = $this->store();

        if (!SavedView::validName($name)) {
            return $this->refused(self::SAVE_EVENT, 'Vista senza un nome valido.', $query, Routes::VIEW_UNNAMED);
        }

        if ($store->countFor($this->screen) >= SavedView::PER_SCREEN_MAX) {
            return $this->refused(self::SAVE_EVENT, 'Viste salvate oltre il limite dichiarato.', $query, Routes::VIEWS_FULL);
        }

        $replaced = $store->save($this->screen, $name, $query);

        return $this->done(
            self::SAVE_EVENT,
            $replaced ? 'Vista risalvata al posto di quella con lo stesso nome.' : 'Vista salvata.',
            $query,
            $replaced ? Routes::VIEW_REPLACED : Routes::VIEW_STORED,
        );
    }

    /**
     * Toglie una vista salvata. Un invio ripetuto riceve lo stesso esito.
     *
     * @return array{event: string, denied: bool, repeated: bool, id: ?int, detail: string, back: string}
     */
    public function forget(): array
    {
        $query = $this->readQuery();
        $id = (int) ($this->context->form(self::IDENTIFIER_FIELD) ?? '0');
        $removed = $this->store()->forget($id, $this->screen);

        return $removed
            ? $this->done(self::FORGET_EVENT, 'Vista tolta.', $query, Routes::VIEW_FORGOTTEN, $id)
            : $this->repeated(self::FORGET_EVENT, 'Vista già tolta, o mai stata di chi la toglie: nessun secondo effetto.', $query, Routes::VIEW_FORGOTTEN);
    }

    /**
     * L'esito di un invio negato.
     *
     * @return array{event: string, denied: bool, repeated: bool, id: ?int, detail: string, back: string}
     */
    private function refused(string $event, string $detail, string $query, string $outcome): array
    {
        return [
            'event' => $event,
            'denied' => true,
            'repeated' => false,
            'id' => null,
            'detail' => $detail,
            'back' => $this->back($query, $outcome),
        ];
    }

    /**
     * L'esito di un invio riuscito.
     *
     * @return array{event: string, denied: bool, repeated: bool, id: ?int, detail: string, back: string}
     */
    private function done(string $event, string $detail, string $query, string $outcome, ?int $id = null): array
    {
        return [
            'event' => $event,
            'denied' => false,
            'repeated' => false,
            'id' => $id,
            'detail' => $detail,
            'back' => $this->back($query, $outcome),
        ];
    }

    /**
     * L'esito di un invio ripetuto, che non tocca niente.
     *
     * @return array{event: string, denied: bool, repeated: bool, id: ?int, detail: string, back: string}
     */
    private function repeated(string $event, string $detail, string $query, string $outcome): array
    {
        return [
            'event' => $event,
            'denied' => false,
            'repeated' => true,
            'id' => null,
            'detail' => $detail,
            'back' => $this->back($query, $outcome),
        ];
    }

    /** L'elenco com'era, con l'esito da annunciare. */
    private function back(string $query, string $outcome): string
    {
        $glue = $query === '' ? '?' : '?' . $query . '&';

        return $this->listPath . $glue . Routes::OUTCOME . '=' . $outcome;
    }

    /**
     * La stringa di ricerca inviata, riscritta come la compone l'elenco.
     *
     * @throws ValidationError se non ha la forma di una vista o, riscritta, supera il limite
     */
    private function readQuery(): string
    {
        $written = $this->context->form(self::QUERY_FIELD) ?? '';

        if (!SavedView::validQuery($written)) {
            throw new ValidationError([self::QUERY_FIELD], 'Vista con una forma che nessun elenco compone.');
        }

        $params = [];
        parse_str($written, $params);

        $reader = static fn (string $field): ?string => isset($params[$field]) && is_string($params[$field])
            ? $params[$field]
            : null;

        $composed = SavedView::queryOf(($this->canonical)($reader));

        if (!SavedView::validQuery($composed)) {
            throw new ValidationError([self::QUERY_FIELD], 'Vista che, riscritta dall\'elenco, supera la lunghezza che si conserva.');
        }

        return $composed;
    }

    /** Il deposito delle viste salvate, legato alla persona e al suo ruolo. */
    private function store(): SavedViews
    {
        $membership = $this->context->membership();
        $identity = $this->context->identity();

        if ($membership === null || $identity === null) {
            throw new ForbiddenError('Viste salvate raggiunte senza identità o senza appartenenza.');
        }

        return new SavedViews($this->context->database(), $identity, $membership->role);
    }
}
