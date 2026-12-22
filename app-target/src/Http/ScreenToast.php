<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\View\Component;

/** L'avviso comune a obiettivi, finanziamenti e movimenti. */
trait ScreenToast
{
    /** Un messaggio di esito. */
    private function toast(?string $id, string $tone, string $titleKey, string $text, ?array $action = null): string
    {
        return Component::render(Component::TOAST, [
            'id' => $id,
            'tone' => $tone,
            'title' => $this->context->text($titleKey),
            'text' => $text,
            'dismissible' => true,
            'transient' => $tone === Component::TONE_SUCCESS,
            'close' => $this->context->text('toast.close'),
            'action' => $action,
        ]);
    }
}
