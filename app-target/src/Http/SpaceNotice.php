<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\Core\MailKind;

/** Le lettere alle persone di uno spazio, quando un'altra di loro chiede o decide qualcosa. */
trait SpaceNotice
{
    /**
     * Scrive a ciascuna persona, tranne a chi ha provocato la lettera.
     *
     * @param list<array{user: int, name: string, email: string}> $people
     * @param int                   $author chi ha provocato la lettera
     * @param string                $text   il prefisso dei testi della lettera
     * @param array<string, string> $values i valori propri della lettera
     */
    private function tell(array $people, int $author, string $text, array $values): void
    {
        $language = $this->context->language();

        foreach ($people as $person) {
            if ($person['user'] === $author || $person['email'] === '') {
                continue;
            }

            $this->context->queueMail(
                $person['email'],
                $this->context->text($text . '.subject'),
                $this->context->text($text . '.body', $values + [
                    'name' => $person['name'],
                    'product' => $this->context->text('app.name'),
                ]),
                MailKind::Person,
                $language,
            );
        }
    }
}
