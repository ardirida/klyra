<?php
declare(strict_types=1);

namespace Wf\View;

/**
 * La scheda delle anteprime nei programmi di messaggistica.
 *
 * Uguale su ogni pagina, con il solo nome del prodotto: il titolo di una pagina direbbe che qualcuno guarda i
 * propri conti.
 */
final class Share
{
    public const IMAGE = '/assets/img/share-card.png';

    /** Le misure vere dell'immagine. */
    public const IMAGE_WIDTH = 1200;
    public const IMAGE_HEIGHT = 630;

    /** Tipo e lingua della scheda. */
    public const TYPE = 'website';
    public const LOCALE = 'it_IT';

    public const CARD = 'summary_large_image';

    /**
     * La scheda pronta, oppure null se l'indirizzo di base non è assoluto.
     *
     * @param array<string, string> $text
     * @return array{site: string, title: string, description: string, imageAlt: string, url: string, image: string, imageWidth: string, imageHeight: string, type: string, locale: string, card: string}|null
     */
    public static function card(string $baseUrl, array $text): ?array
    {
        $base = rtrim(trim($baseUrl), '/');

        if (!str_starts_with($base, 'http://') && !str_starts_with($base, 'https://')) {
            return null;
        }

        return [
            'site' => $text['app.name'] ?? '',
            'title' => $text['share.title'] ?? '',
            'description' => $text['share.description'] ?? '',
            'imageAlt' => $text['share.image.alt'] ?? '',
            'url' => $base . '/',
            'image' => $base . Asset::name(self::IMAGE),
            'imageWidth' => (string) self::IMAGE_WIDTH,
            'imageHeight' => (string) self::IMAGE_HEIGHT,
            'type' => self::TYPE,
            'locale' => self::LOCALE,
            'card' => self::CARD,
        ];
    }
}
