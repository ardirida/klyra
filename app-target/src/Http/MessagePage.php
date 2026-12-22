<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\Core\Response;
use Wf\Core\Routes;
use Wf\Security\Csrf;

/** La pagina che dice una cosa sola e offre il passo successivo. */
final class MessagePage
{
    private const TITLE = '.title';
    private const TEXT = '.text';

    /** Il corpo della pagina; il collegamento è facoltativo. */
    public static function render(
        Context $context,
        string $key,
        ?string $path = null,
        ?string $linkKey = null,
        ?string $text = null,
    ): string {
        $title = $context->text($key . self::TITLE);
        $token = $context->csrfToken();

        return Response::view(__DIR__ . '/../View/message.php', [
            'view' => $context->viewAttributes(),
            'colophon' => $context->colophon(),
            'title' => $title,
            'name' => $context->text('app.name'),
            'share' => $context->share(),
            'heading' => $title,
            'text' => $text ?? $context->text($key . self::TEXT),
            'linkLabel' => $linkKey === null ? null : $context->text($linkKey),
            'linkPath' => $path,
            'signOut' => $token === '' ? null : [
                'path' => Routes::SIGN_OUT,
                'label' => $context->text('nav.signout'),
                'token' => $token,
                'tokenField' => Csrf::FIELD,
            ],
        ]);
    }
}
