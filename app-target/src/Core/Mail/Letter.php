<?php
declare(strict_types=1);

namespace Wf\Core\Mail;

/**
 * La lettera: la forma HTML di un messaggio che nasce come testo, composta al momento della consegna.
 *
 * Ogni paragrafo resta un paragrafo, e quello fatto solo di un indirizzo diventa il pulsante che lo apre. L'impaginazione
 * usa tabelle e stili scritti sugli elementi, come vogliono i programmi di posta, e ogni valore passa dalla codifica HTML.
 */
final class Letter
{
    /** La larghezza massima della lettera, quella che ogni programma di posta mostra per intero. */
    public const WIDTH = 600;

    /** I colori della lettera nei due temi, copiati dai ruoli del prodotto perché la posta non legge il foglio di stile. */
    public const PALETTE = [
        'bg' => ['#F1F5F9', '#020618'],
        'surface' => ['#FFFFFF', '#0F172B'],
        'text' => ['#0F172B', '#F8FAFC'],
        'muted' => ['#5F718B', '#90A1B9'],
        'rule' => ['#E2E8F0', '#1D293D'],
        'action' => ['#5F5EFF', '#5F5EFF'],
        'onAction' => ['#FFFFFF', '#FFFFFF'],
        'link' => ['#4F39F6', '#A3B3FF'],
    ];

    /**
     * Il gradiente dell'accento della vetrina, dal colore della marca al viola e al fucsia, nei due temi.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    public const ACCENT = [
        'from' => ['#5F5EFF', '#A3B3FF'],
        'middle' => ['#8E51FF', '#C4B4FF'],
        'to' => ['#E12AFB', '#F4A8FF'],
    ];

    /** Il riflesso in alto a destra del pulsante, come quello della vetrina. */
    private const ACTION_GLOW = '#7C86FF';

    /** L'aurora: il colore della marca sul fondo, più forte nel tema scuro. */
    private const AURORA = ['rgba(95,94,255,0.16)', 'rgba(95,94,255,0.34)'];
    private const AURORA_TAIL = ['rgba(142,81,255,0.10)', 'rgba(142,81,255,0.22)'];

    /** I caratteri: quelli del sistema, perché la posta non scarica i caratteri dell'installazione. */
    private const FONT = "-apple-system, BlinkMacSystemFont, 'SF Pro Text', 'Segoe UI Variable Text', 'Segoe UI', Roboto, 'Helvetica Neue', Helvetica, Arial, sans-serif";
    private const FONT_DISPLAY = "-apple-system, BlinkMacSystemFont, 'SF Pro Display', 'Segoe UI Variable Display', 'Segoe UI', Roboto, 'Helvetica Neue', Helvetica, Arial, sans-serif";

    /** Il logo servito dall'installazione per i due fondi, fuori dagli asset perché i suoi nomi non cambiano. */
    private const LOGO_LIGHT = '/logo-on-light.png';
    private const LOGO_DARK = '/logo-on-dark.png';
    private const LOGO_WIDTH = 104;
    private const LOGO_HEIGHT = 37;

    /** Un paragrafo che è solo un indirizzo web, cifrato o in chiaro, senza spazi. */
    private const LINK = '~\Ahttps?://[^\s<>"]+\z~';

    /** I caratteri invisibili che chiudono la riga d'anteprima, perché il programma non ci attacchi il corpo. */
    private const PREVIEW_FILL = 60;

    /**
     * Riceve l'indirizzo dell'installazione, il nome del prodotto, la parola del pulsante e la riga del piede.
     *
     * @param string $origin  l'indirizzo dell'installazione, da cui si prende il logo
     * @param string $product il nome del prodotto, testo alternativo del logo e firma del piede
     * @param string $action  la parola del pulsante
     * @param string $tagline la riga che accompagna il nome nel piede
     */
    public function __construct(
        private readonly string $origin,
        private readonly string $product,
        private readonly string $action,
        private readonly string $tagline = '',
    ) {
    }

    /**
     * I paragrafi di un testo, separati da una riga vuota. Pura.
     *
     * @return list<string>
     */
    public static function paragraphs(string $text): array
    {
        $normalised = str_replace(["\r\n", "\r"], "\n", $text);
        $parts = preg_split('~\n[ \t]*\n~', $normalised) ?: [];

        return array_values(array_filter(array_map('trim', $parts), static fn (string $part): bool => $part !== ''));
    }

    /** Se un paragrafo è soltanto un indirizzo web. Funzione pura. */
    public static function isLink(string $paragraph): bool
    {
        return preg_match(self::LINK, $paragraph) === 1;
    }

    /** La forma HTML del messaggio. Pura. */
    public function html(string $subject, string $text, string $language): string
    {
        $paragraphs = self::paragraphs($text);
        $preview = '';

        foreach (array_slice($paragraphs, 1) as $paragraph) {
            if (!self::isLink($paragraph)) {
                $preview = $paragraph;

                break;
            }
        }

        $body = '';
        $commanded = false;

        foreach ($paragraphs as $paragraph) {
            if (self::isLink($paragraph)) {
                $body .= $commanded ? $this->addressParagraph($paragraph) : $this->command($paragraph) . $this->addressParagraph($paragraph);
                $commanded = true;

                continue;
            }

            $body .= $this->paragraph($paragraph);
        }

        $light = static fn (string $role): string => self::PALETTE[$role][0];
        $dark = static fn (string $role): string => self::PALETTE[$role][1];
        $origin = rtrim($this->origin, '/');

        return '<!doctype html>' . "\n"
            . '<html lang="' . self::escape($language) . '" xmlns="http://www.w3.org/1999/xhtml" xmlns:v="urn:schemas-microsoft-com:vml" xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:w="urn:schemas-microsoft-com:office:word">' . "\n"
            . "<head>\n"
            . '<meta charset="utf-8">' . "\n"
            . '<meta name="viewport" content="width=device-width, initial-scale=1">' . "\n"
            . '<meta name="x-apple-disable-message-reformatting">' . "\n"
            . '<meta name="format-detection" content="telephone=no, date=no, address=no, email=no, url=no">' . "\n"
            . '<meta name="color-scheme" content="light dark">' . "\n"
            . '<meta name="supported-color-schemes" content="light dark">' . "\n"
            . '<title>' . self::escape($subject) . "</title>\n"
            . "<!--[if mso]><noscript><xml><o:OfficeDocumentSettings><o:PixelsPerInch>96</o:PixelsPerInch></o:OfficeDocumentSettings></xml></noscript><![endif]-->\n"
            . "<style>\n"
            . ':root{color-scheme:light dark;supported-color-schemes:light dark}' . "\n"
            . 'body{-webkit-font-smoothing:antialiased;-webkit-text-size-adjust:100%;text-size-adjust:100%}' . "\n"
            . '@media (prefers-color-scheme: dark){'
            . '.k-bg{background-color:' . $dark('bg') . '!important}'
            . '.k-aurora{background-image:' . self::aurora(1) . '!important}'
            . '.k-text{color:' . $dark('text') . '!important}'
            . '.k-muted{color:' . $dark('muted') . '!important}'
            . '.k-link{color:' . $dark('link') . '!important}'
            . '.k-rule{border-color:' . $dark('rule') . '!important}'
            . '.k-filo{background-color:' . self::ACCENT['from'][1] . '!important;background-image:' . self::accent(1) . '!important}'
            . '.k-logo-light{display:none!important}'
            . '.k-logo-dark{display:block!important;max-height:none!important}'
            . "}\n"
            . '[data-ogsc] .k-text{color:' . $dark('text') . '!important}'
            . '[data-ogsc] .k-muted{color:' . $dark('muted') . '!important}'
            . '[data-ogsc] .k-link{color:' . $dark('link') . '!important}' . "\n"
            . '@media (max-width: 620px){'
            . '.k-pad{padding-left:0!important;padding-right:0!important}'
            . '.k-titolo{font-size:28px!important}'
            . '.k-spazio{padding-top:40px!important}'
            . "}\n"
            . "</style>\n"
            . "</head>\n"
            . '<body class="k-bg" style="margin:0;padding:0;background-color:' . $light('bg') . ';">' . "\n"
            . '<div style="display:none;max-height:0;overflow:hidden;mso-hide:all;">' . self::escape($preview) . "\n</div>\n"
            . '<div style="display:none;max-height:0;overflow:hidden;mso-hide:all;">' . str_repeat('&#847;&zwnj;&nbsp;', self::PREVIEW_FILL) . "</div>\n"
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="' . $light('bg') . '" class="k-bg k-aurora" style="background-color:' . $light('bg') . ';background-image:' . self::aurora(0) . ';">' . "\n"
            . '<tr><td align="center" style="padding:40px 20px 48px;">' . "\n"
            . '<!--[if mso]><table role="presentation" width="' . self::WIDTH . '" cellpadding="0" cellspacing="0" border="0"><tr><td><![endif]-->' . "\n"
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:' . self::WIDTH . 'px;">' . "\n"
            . '<tr><td class="k-pad" style="padding:0 24px;">'
            . '<img class="k-logo-light" src="' . self::escape($origin . self::LOGO_LIGHT) . '" width="' . self::LOGO_WIDTH . '" height="' . self::LOGO_HEIGHT . '" alt="' . self::escape($this->product) . '" style="display:block;border:0;outline:none;width:' . self::LOGO_WIDTH . 'px;height:auto;">'
            . '<!--[if !mso]><!--><img class="k-logo-dark" src="' . self::escape($origin . self::LOGO_DARK) . '" width="' . self::LOGO_WIDTH . '" height="' . self::LOGO_HEIGHT . '" alt="' . self::escape($this->product) . '" style="display:none;max-height:0;overflow:hidden;border:0;outline:none;width:' . self::LOGO_WIDTH . 'px;height:auto;"><!--<![endif]-->'
            . "</td></tr>\n"
            . '<tr><td class="k-pad k-spazio" style="padding:64px 24px 0;">' . "\n"
            . '<table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr><td class="k-filo" width="56" height="3" bgcolor="' . self::ACCENT['from'][0] . '" style="width:56px;height:3px;font-size:0;line-height:0;border-radius:3px;background-color:' . self::ACCENT['from'][0] . ';background-image:' . self::accent(0) . ';">&nbsp;</td></tr></table>' . "\n"
            . '<h1 class="k-text k-titolo" style="margin:28px 0 28px;font-family:' . self::FONT_DISPLAY . ';font-size:34px;line-height:1.12;font-weight:600;letter-spacing:-0.025em;color:' . $light('text') . ';">' . self::escape($subject) . "</h1>\n"
            . $body
            . "</td></tr>\n"
            . '<tr><td class="k-pad" style="padding:40px 24px 0;">' . "\n"
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td class="k-rule" style="height:1px;font-size:0;line-height:0;border-top:1px solid ' . $light('rule') . ';">&nbsp;</td></tr></table>' . "\n"
            . $this->signature($origin)
            . "</td></tr>\n"
            . "</table>\n"
            . "<!--[if mso]></td></tr></table><![endif]-->\n"
            . "</td></tr>\n"
            . "</table>\n"
            . "</body>\n"
            . "</html>\n";
    }

    /** Un paragrafo di testo, con gli a capo interni tenuti. */
    private function paragraph(string $paragraph): string
    {
        return '<p class="k-text" style="margin:0 0 18px;font-family:' . self::FONT . ';font-size:17px;line-height:1.6;letter-spacing:-0.005em;color:' . self::PALETTE['text'][0] . ';">'
            . nl2br(self::escape($paragraph), false)
            . "</p>\n";
    }

    /** Il pulsante a pillola che apre l'indirizzo: una tabella per tutti, e la forma vettoriale per Outlook. */
    private function command(string $address): string
    {
        $href = self::escape($address);
        $label = self::escape($this->action);
        $action = self::PALETTE['action'][0];
        $onAction = self::PALETTE['onAction'][0];

        return '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:14px 0 18px;"><tr><td>'
            . '<!--[if mso]><v:roundrect xmlns:v="urn:schemas-microsoft-com:vml" href="' . $href . '" style="height:52px;v-text-anchor:middle;width:260px;" arcsize="50%" stroke="f" fillcolor="' . $action . '"><w:anchorlock/><center style="color:' . $onAction . ';font-family:Arial,sans-serif;font-size:16px;font-weight:bold;">' . $label . '</center></v:roundrect><![endif]-->'
            . '<!--[if !mso]><!--><a href="' . $href . '" style="display:inline-block;padding:16px 30px;border-radius:999px;background-color:' . $action . ';background-image:radial-gradient(120% 90% at 100% 0%,' . self::ACTION_GLOW . ',rgba(124,134,255,0) 60%);box-shadow:0 10px 26px -8px rgba(95,94,255,0.55),inset 0 1px 0 rgba(255,255,255,0.22);color:' . $onAction . ';font-family:' . self::FONT . ';font-size:16px;line-height:20px;font-weight:600;letter-spacing:-0.005em;text-decoration:none;mso-hide:all;">' . $label . '</a><!--<![endif]-->'
            . "</td></tr></table>\n";
    }

    /** L'indirizzo scritto per intero, per chi il comando non lo vede o lo vuole copiare. */
    private function addressParagraph(string $address): string
    {
        $href = self::escape($address);

        return '<p class="k-muted" style="margin:0 0 18px;font-family:' . self::FONT . ';font-size:13px;line-height:1.55;color:' . self::PALETTE['muted'][0] . ';word-break:break-all;">'
            . '<a class="k-link" href="' . $href . '" style="color:' . self::PALETTE['link'][0] . ';text-decoration:underline;text-underline-offset:2px;">' . $href . '</a>'
            . "</p>\n";
    }

    /** Il piede: il nome con la sua riga, e l'indirizzo dell'installazione da cui il messaggio parte. */
    private function signature(string $origin): string
    {
        $muted = self::PALETTE['muted'][0];
        $text = self::PALETTE['text'][0];
        $host = (string) (parse_url($origin, PHP_URL_HOST) ?? '');
        $line = '<strong class="k-text" style="font-weight:600;color:' . $text . ';">' . self::escape($this->product) . '</strong>'
            . ($this->tagline === '' ? '' : '&nbsp;&nbsp;' . self::escape($this->tagline));
        $place = $host === ''
            ? ''
            : '<br><a class="k-muted" href="' . self::escape($origin) . '" style="color:' . $muted . ';text-decoration:none;">' . self::escape($host) . '</a>';

        return '<p class="k-muted" style="margin:20px 0 0;font-family:' . self::FONT . ';font-size:13px;line-height:1.6;color:' . $muted . ';">' . $line . $place . "</p>\n";
    }

    /** L'aurora del fondo, nel tema chiaro o scuro. */
    private static function aurora(int $theme): string
    {
        return 'radial-gradient(70% 380px at 92% 0%,' . self::AURORA[$theme] . ',rgba(95,94,255,0) 70%),'
            . 'radial-gradient(50% 300px at 0% 100%,' . self::AURORA_TAIL[$theme] . ',rgba(142,81,255,0) 70%)';
    }

    /** Il filo dell'accento, nel tema chiaro o scuro. */
    private static function accent(int $theme): string
    {
        return 'linear-gradient(100deg,' . self::ACCENT['from'][$theme] . ' 10%,' . self::ACCENT['middle'][$theme] . ' 55%,' . self::ACCENT['to'][$theme] . ' 100%)';
    }

    /** La codifica HTML per testo e attributi, con l'apostrofo numerico che anche Outlook conosce. */
    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401, 'UTF-8');
    }
}
