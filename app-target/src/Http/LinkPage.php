<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\Core\Response;
use Wf\Core\Routes;
use Wf\Security\Csrf;
use Wf\Security\FormTicket;

/**
 * La pagina pubblica di un collegamento arrivato per posta: una frase e un pulsante.
 *
 * Aprirla non fa niente, perché i programmi di posta seguono i collegamenti in anticipo: agisce solo l'invio.
 */
trait LinkPage
{
    /**
     * La pagina del collegamento, oppure la stessa senza il modulo e con la ragione per cui non vale più.
     *
     * @param string $text   il prefisso dei testi: titolo, spiegazione, pulsante e ritorno all'accesso
     * @param string $action dove va l'invio, con il valore del collegamento in fondo
     * @param string $fields i campi del modulo già resi, se il pulsante da solo non basta
     */
    private function linkPage(string $text, string $action, ?string $failure = null, string $fields = ''): string
    {
        $ticket = $this->context->formTicket();

        return Response::view(__DIR__ . '/../View/confirm.php', [
            'view' => $this->context->viewAttributes(),
            'colophon' => $this->context->colophon(),
            'title' => $this->context->text($text . '.title'),
            'name' => $this->context->text('app.name'),
            'share' => $this->context->share(),
            'intro' => $this->context->text($text . '.intro'),
            'submitLabel' => $this->context->text($text . '.submit'),
            'actionPath' => $action,
            'backLabel' => $this->context->text($text . '.back'),
            'backPath' => Routes::SIGN_IN,
            'failure' => $failure,
            'fields' => $fields,
            'token' => Csrf::tokenFor(FormTicket::fingerprint($ticket), $this->context->key()),
            'tokenField' => Csrf::FIELD,
        ]);
    }
}
