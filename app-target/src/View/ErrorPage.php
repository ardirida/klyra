<?php
declare(strict_types=1);

namespace Wf\View;

use Wf\Core\LegalText;
use Wf\Core\Maintenance;
use Wf\Core\Routes;
use Wf\Core\Url;

/**
 * Il contenuto di una pagina di errore: che cosa dice e dove porta.
 *
 * Funzioni pure: non apre il database, non pretende la configurazione e non mostra il menu, perché il guasto
 * può essere proprio lì.
 */
final class ErrorPage
{
    /** Il passo avanti per codice: accesso senza sessione, membri per il ruolo, altrimenti la pagina iniziale. */
    public const ACTIONS = [
        401 => [Routes::SIGN_IN, 'error.action.signin'],
        403 => [Routes::MEMBERS, 'error.action.members'],
        404 => [Routes::HOME, 'error.action.home'],
        405 => [Routes::HOME, 'error.action.home'],
        409 => [Routes::HOME, 'error.action.home'],
        413 => [Routes::HOME, 'error.action.home'],
        422 => [Routes::HOME, 'error.action.home'],
        429 => [Routes::HOME, 'error.action.home'],
        500 => [Routes::HOME, 'error.action.home'],
    ];

    public const TOO_MANY = 429;

    /** Il codice di un valore che non si legge, con le chiavi per quando non c'è un modulo da salvare. */
    public const INVALID = 422;
    public const ADDRESS_TITLE = 'error.422.address.title';
    public const ADDRESS_TEXT = 'error.422.address.text';
    public const ADDRESS_ACTION = 'error.action.list';

    public const TOO_LARGE = 413;

    /** Il codice della richiesta rimandata per carico: lo stesso dell'installazione mancante, con altre frasi. */
    public const OVERLOADED = 503;

    /** Le chiavi del rifiuto per carico. */
    public const OVERLOADED_TITLE = 'error.overloaded.title';
    public const OVERLOADED_TEXT = 'error.overloaded.text';

    /** Le chiavi della dipendenza essenziale che non risponde. */
    public const UNAVAILABLE_TITLE = 'error.unavailable.title';
    public const UNAVAILABLE_TEXT = 'error.unavailable.text';

    /** Il nome dell'attesa nella frase che la annuncia. */
    public const WAIT = 'wait';

    /**
     * La frase di chi ha chiesto troppo, con l'attesa a parole al posto che il catalogo decide.
     *
     * @param array<string, string> $text
     */
    public static function throttledText(string $wait, array $text): string
    {
        return Text::fill($text['error.' . self::TOO_MANY . '.text'] ?? '', [self::WAIT => $wait]);
    }

    /**
     * La pagina di chi ha chiesto troppo in poco tempo.
     *
     * @param array<string, string> $text
     * @param array<string, mixed> $cookies
     * @return array<string, mixed>
     */
    public static function throttled(string $wait, array $text, array $cookies): array
    {
        $content = self::content(self::TOO_MANY, null, $text, $cookies);
        $content['text'] = self::throttledText($wait, $text);

        return $content;
    }

    /**
     * La pagina della richiesta rimandata per carico; il passo avanti è la pagina iniziale.
     *
     * @param array<string, string> $text
     * @param array<string, mixed> $cookies
     * @return array<string, mixed>
     */
    public static function overloaded(array $text, array $cookies): array
    {
        $content = self::content(self::OVERLOADED, null, $text, $cookies);
        $content['title'] = $text[self::OVERLOADED_TITLE];
        $content['text'] = $text[self::OVERLOADED_TEXT];
        $content['actionPath'] = Routes::HOME;
        $content['actionLabel'] = $text['error.action.home'];

        return $content;
    }

    /**
     * La pagina della dipendenza che non risponde, con il riferimento al registro e senza passo avanti.
     *
     * @param array<string, string> $text
     * @param array<string, mixed> $cookies
     * @return array<string, mixed>
     */
    public static function unavailable(?string $reference, array $text, array $cookies): array
    {
        $content = self::content(self::OVERLOADED, $reference, $text, $cookies);
        $content['title'] = $text[self::UNAVAILABLE_TITLE];
        $content['text'] = $text[self::UNAVAILABLE_TEXT];
        $content['actionPath'] = null;
        $content['actionLabel'] = null;

        return $content;
    }

    /**
     * La frase con il tempo che manca alla riapertura; passata la finestra non ha numero.
     *
     * @param ?int $remaining i secondi che mancano, null se la finestra è passata
     * @param array<string, string> $text
     */
    public static function maintenanceText(?int $remaining, array $text): string
    {
        $sentence = $text[Maintenance::waitKey($remaining)] ?? '';

        if ($remaining === null) {
            return $sentence;
        }

        return Text::fill($sentence, [Maintenance::NUMBER => (string) Maintenance::minutesLeft($remaining)]);
    }

    /**
     * La pagina del sito chiuso per un intervento, senza passo avanti.
     *
     * @param ?int $remaining i secondi che mancano, null se la finestra è passata
     * @param array<string, string> $text
     * @param array<string, mixed> $cookies
     * @return array<string, mixed>
     */
    public static function maintenance(?int $remaining, array $text, array $cookies): array
    {
        $content = self::content(Maintenance::STATUS, null, $text, $cookies);
        $content['title'] = $text[Maintenance::TITLE_TEXT];
        $content['text'] = self::maintenanceText($remaining, $text);
        $content['actionPath'] = null;
        $content['actionLabel'] = null;

        return $content;
    }

    /**
     * La pagina di un invio mentre il sito è in sola lettura: quello scritto non è stato salvato.
     *
     * @param array<string, string> $text
     * @param array<string, mixed> $cookies
     * @return array<string, mixed>
     */
    public static function readOnly(array $text, array $cookies): array
    {
        $content = self::content(Maintenance::STATUS, null, $text, $cookies);
        $content['title'] = $text[Maintenance::READ_ONLY_TITLE_TEXT];
        $content['text'] = $text[Maintenance::READ_ONLY_TEXT];
        $content['actionPath'] = null;
        $content['actionLabel'] = null;

        return $content;
    }

    /**
     * I valori della pagina, pronti da stampare. Delle chiavi di configurazione sbagliate si dice il nome, mai il valore.
     *
     * @param array<string, string> $text
     * @param array<string, mixed> $cookies
     * @param array{configKeys?: ?list<string>, listPath?: ?string} $special le chiavi da correggere e l'elenco a cui tornare
     * @return array<string, mixed>
     */
    public static function content(int $status, ?string $reference, array $text, array $cookies, array $special = []): array
    {
        $configKeys = $special['configKeys'] ?? null;
        $listPath = $special['listPath'] ?? null;
        $title = $text['error.' . $status . '.title'];
        $body = $text['error.' . $status . '.text'];
        $action = self::ACTIONS[$status] ?? null;

        if ($status === self::INVALID && $listPath !== null && !Url::leaves($listPath)) {
            $title = $text[self::ADDRESS_TITLE];
            $body = $text[self::ADDRESS_TEXT];
            $action = [$listPath, self::ADDRESS_ACTION];
        }

        if ($configKeys !== null) {
            $title = $text['config.title'];
            $body = Text::fill($text['config.text'], ['keys' => implode(', ', $configKeys)]);
            $action = null;
        }

        return [
            'view' => Preferences::attributes(Preferences::of($cookies)),
            'colophon' => Colophon::of($text),
            'share' => null,
            'status' => $status,
            'title' => $title,
            'text' => $body,
            'name' => $text['app.name'],
            'reference' => $reference,
            'referenceLabel' => $text['error.reference.label'],
            'referenceText' => Text::fill($text['error.reference.text'], ['channel' => LegalText::REPORT_CHANNEL]),
            'actionPath' => $action === null ? null : $action[0],
            'actionLabel' => $action === null ? null : $text[$action[1]],
        ];
    }
}
