<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\Core\Logger;
use Wf\Core\Response;
use Wf\Core\Routes;
use Wf\Data\EventLog;
use Wf\View\Component;

/** Le risposte ai gesti sulle viste salvate, comuni a conti e movimenti. */
trait SavedViewReplies
{
    /**
     * Registra l'esito e torna all'elenco. Un invio ripetuto va solo nel log.
     *
     * @param array{event: string, denied: bool, repeated: bool, id: ?int, detail: string, back: string} $outcome
     */
    private function viewDone(array $outcome, int $identity): Response
    {
        if ($outcome['repeated']) {
            $this->context->logger()->write(Logger::INFO, $outcome['event'], 'repeated', $outcome['detail'], $identity);
        } else {
            $this->context->events()->record(
                $outcome['event'],
                $outcome['denied'] ? EventLog::DENIED : EventLog::SUCCESS,
                $identity,
                $outcome['id'],
            );
            $this->context->logger()->write(
                $outcome['denied'] ? Logger::WARNING : Logger::INFO,
                $outcome['event'],
                $outcome['denied'] ? 'denied' : 'success',
                $outcome['detail'],
                $identity,
            );
        }

        return Response::redirect(Response::STATUS_SEE_OTHER, $outcome['back']);
    }

    /** Il messaggio con l'esito di un invio sulle viste salvate. */
    private function viewNoticeFor(?string $outcome): ?string
    {
        $notice = match ($outcome) {
            Routes::VIEW_STORED => [Component::TONE_SUCCESS, 'notice.done', 'views.stored'],
            Routes::VIEW_REPLACED => [Component::TONE_SUCCESS, 'notice.done', 'views.replaced'],
            Routes::VIEW_FORGOTTEN => [Component::TONE_SUCCESS, 'notice.done', 'views.forgotten'],
            Routes::VIEW_UNNAMED => [Component::TONE_DANGER, 'notice.failed', 'views.unnamed'],
            Routes::VIEWS_FULL => [Component::TONE_DANGER, 'notice.failed', 'views.full'],
            default => null,
        };

        if ($notice === null) {
            return null;
        }

        [$tone, $title, $text] = $notice;

        return $this->toast(self::VIEW_NOTICE_ID, $tone, $title, $this->context->text($text));
    }
}
