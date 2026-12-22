<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\View\Component;

/** La scheda comune a obiettivi, finanziamenti e scenari. */
trait ScreenCard
{
    /** Un riquadro con titolo, corpo e nota. */
    private function card(string $titleKey, string $body, ?string $note): string
    {
        return Component::render(Component::CARD, [
            'title' => $this->context->text($titleKey),
            'level' => 2,
            'hidden' => false,
            'lead' => null,
            'body' => $body,
            'note' => $note,
            'action' => null,
        ]);
    }
}
