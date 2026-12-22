<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\Data\ApiTokens;
use Wf\View\Component;

/**
 * La scelta di togliere anche le chiavi dell'API, nei gesti che chiudono gli altri dispositivi.
 *
 * Una chiave legge i dati senza una sessione, quindi chiudere le sessioni non la ferma. La casella nasce spuntata: chi
 * reagisce a un sospetto non deve ricordarsene.
 */
trait KeysChoice
{
    /** Il campo della scelta e il valore della casella spuntata. */
    public const KEYS_FIELD = 'keys';
    public const KEYS_ON = '1';

    /**
     * La casella già resa, vuota per chi non ha chiavi attive.
     *
     * @param string $form il nome del modulo che la porta, da cui nasce l'identificativo
     */
    private function keysChoice(int $userId, string $form): string
    {
        $active = (new ApiTokens($this->context->database()))->activeOf($userId, $this->context->now());

        return $active === 0 ? '' : Component::render(Component::FIELD, [
            'id' => $form . '-keys',
            'name' => self::KEYS_FIELD,
            'label' => $this->context->plural('api.keys.choice', $active),
            'type' => 'checkbox',
            'value' => self::KEYS_ON,
            'checked' => true,
            'hint' => null,
            'error' => null,
            'required' => false,
            'disabled' => false,
            'autocomplete' => null,
            'inputmode' => null,
            'maxlength' => null,
            'options' => [],
        ]);
    }

    /** Revoca le chiavi della persona se la casella è arrivata spuntata. */
    private function revokeChosenKeys(int $userId): void
    {
        if ($this->context->form(self::KEYS_FIELD) === self::KEYS_ON) {
            $this->context->revokeKeys($userId);
        }
    }
}
