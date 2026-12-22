<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\Core\Response;
use Wf\Core\Routes;
use Wf\View\Shortcuts;

/** La pagina di aiuto, aperta anche a chi non è ancora entrato. */
final class Help
{
    /** La larghezza minima verificata, in pixel: coincide con il token del foglio di stile. */
    public const MINIMUM_WIDTH_PX = 320;

    /** Riceve il contesto della richiesta: da lì vengono sessione, preferenze e testi. */
    public function __construct(private readonly Context $context)
    {
    }

    /** La pagina di aiuto, uguale per chi è entrato e per chi no, salvo il menu. */
    public function page(): Response
    {
        $inside = $this->context->identity() !== null && $this->context->secondFactorSettled();

        if ($inside) {
            $this->context->streamHead();
        }

        $view = Response::view(__DIR__ . '/../View/help.php', [
            'view' => $this->context->viewAttributes(),
            'colophon' => $this->context->colophon(),
            'title' => $this->context->text('help.title'),
            'name' => $this->context->text('app.name'),
            'share' => $this->context->share(),
            'navigation' => $inside ? $this->context->navigation() : null,
            'intro' => $this->context->text('help.intro'),
            'shortcuts' => [
                'id' => Shortcuts::MAP_ID,
                'title' => $this->context->text('shortcut.title'),
                'text' => $this->context->text('shortcut.text'),
                'open' => $this->context->text('shortcut.open'),
                'off' => $this->context->text('shortcut.off'),
            ],
            'palette' => [
                'title' => $this->context->text('palette.title'),
                'text' => $this->context->text('palette.text'),
                'open' => $this->context->text('palette.open'),
            ],
            'sections' => [
                [
                    'heading' => $this->context->text('help.numbers.heading'),
                    'text' => $this->context->text('help.numbers.text'),
                ],
                [
                    'heading' => $this->context->text('help.screens.heading'),
                    'text' => $this->context->text('help.screens.text', ['width' => (string) self::MINIMUM_WIDTH_PX]),
                ],
            ],
            'wordsHeading' => $this->context->text('help.words.heading'),
            'wordsText' => $this->context->text('help.words.text'),
            'entries' => $this->context->glossaryEntries(),
            'back' => Routes::HOME,
            'backLabel' => $this->context->text('help.back'),
            'statementLabel' => $this->context->text('statement.title'),
            'statementPath' => Routes::STATEMENT,
        ]);

        return $inside ? Response::html(Response::STATUS_OK, $view) : Response::revalidated(Response::STATUS_OK, $view);
    }
}
