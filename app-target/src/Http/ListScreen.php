<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\Core\ConflictError;
use Wf\Core\Logger;
use Wf\Data\EventLog;
use Wf\Data\Version;

/** I metodi comuni alle schermate di elenco e dettaglio. */
trait ListScreen
{
    /**
     * Le parti che ogni schermata dichiara allo stesso modo.
     *
     * @return array<string, mixed>
     */
    private function frame(string $title): array
    {
        return [
            'view' => $this->context->viewAttributes(),
            'colophon' => $this->context->colophon(),
            'title' => $this->context->text($title),
            'name' => $this->context->text('app.name'),
            'share' => $this->context->share(),
            'navigation' => $this->context->navigation(),
        ];
    }

    /**
     * Il testo sul limite, con i due numeri dentro.
     *
     * @param array<string, mixed> $quota
     */
    private function limitText(string $key, array $quota): string
    {
        return $this->context->text($key, [
            'used' => (string) $quota['used'],
            'limit' => (string) $quota['limit'],
            'number' => (string) $quota['left'],
        ]);
    }

    /** La revisione su cui è stato costruito l'invio; senza, si chiede di ricaricare. */
    private function revision(): int
    {
        $version = Version::presented($this->context->submission());

        if ($version === null) {
            throw new ConflictError('Invio senza una revisione utilizzabile.');
        }

        return $version;
    }

    /**
     * Registra un gesto riuscito, solo se non è una ripetizione.
     *
     * @param array{result: array<string, mixed>, replayed: bool} $outcome
     */
    private function done(array $outcome, string $event, int $identity, int $id, string $detail): void
    {
        if ($outcome['replayed']) {
            $this->context->logger()->write(
                Logger::INFO,
                $event,
                'repeated',
                'Invio ripetuto: restituito l\'esito del primo, nessun secondo effetto.',
                $identity,
            );

            return;
        }

        $this->context->events()->record($event, EventLog::SUCCESS, $identity, $id);
        $this->context->logger()->write(Logger::INFO, $event, 'success', $detail, $identity);
    }

    /** Registra un rifiuto, nel registro delle azioni e nel log. */
    private function deny(string $event, string $detail): void
    {
        $identity = $this->context->identity();

        $this->context->events()->record($event, EventLog::DENIED, $identity);
        $this->context->logger()->write(Logger::WARNING, $event, 'denied', $detail, $identity);
    }
}
