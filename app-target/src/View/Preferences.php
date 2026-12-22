<?php
declare(strict_types=1);

namespace Wf\View;

use Wf\Core\Language;
use Wf\Core\Routes;
use Wf\Security\SessionCookie;

/**
 * Le preferenze visive di chi guarda: tema, contrasto, effetti, densità e importi nascosti.
 *
 * Il tema sta anche nel profilo, le altre solo nel cookie, che il server legge prima di stampare la pagina.
 * Il valore è posizionale: un campo non valido lo rende assente, uno più corto prende i predefiniti.
 */
final class Preferences
{
    /** Il nome del cookie, che non porta segreti. */
    public const COOKIE = SessionCookie::HOST_PREFIX . 'wf_view';

    /** I campi del modulo, che l'elemento radice porta come attributi. */
    public const THEME = 'theme';
    public const CONTRAST = 'contrast';
    public const EFFECTS = 'effects';
    public const DENSITY = 'density';
    public const PRIVACY = 'privacy';

    /** Il terzo stato del tema è la scelta di seguire il sistema. */
    public const THEME_LIGHT = ThemeChoice::Light->value;
    public const THEME_DARK = ThemeChoice::Dark->value;
    public const THEME_SYSTEM = ThemeChoice::System->value;

    /*
     * Lo sfondo di ciascun tema per la barra del browser, scritto alla lettera: un controllo lo confronta con il foglio.
     */
    public const BAR_LIGHT = '#F1F5F9';
    public const BAR_DARK = '#020618';

    public const CONTRAST_NORMAL = ContrastChoice::Normal->value;
    public const CONTRAST_HIGH = ContrastChoice::High->value;

    /** Automatico lascia decidere al browser in base al dispositivo. */
    public const EFFECTS_AUTO = EffectsChoice::Auto->value;
    public const EFFECTS_FULL = EffectsChoice::Full->value;
    public const EFFECTS_REDUCED = EffectsChoice::Reduced->value;

    /** Compatta stringe i margini interni, non l'area che si tocca. */
    public const DENSITY_COMFORTABLE = DensityChoice::Comfortable->value;
    public const DENSITY_COMPACT = DensityChoice::Compact->value;

    /** Gli importi nascosti diventano punti; è una scelta del dispositivo, non della persona. */
    public const PRIVACY_OFF = PreferenceSwitch::Off->value;
    public const PRIVACY_ON = PreferenceSwitch::On->value;

    private const SEPARATOR = '-';

    /**
     * Le posizioni del valore, nell'ordine in cui il cookie le porta. Il nero pieno e il colore dell'azione non hanno una
     * scelta nella pagina: tengono il posto, perché ogni campo si legge dalla sua posizione.
     *
     * @var list<string>
     */
    private const LAYOUT = [self::THEME, self::CONTRAST, self::EFFECTS, self::DENSITY, 'black', 'accent', self::PRIVACY];

    /**
     * Le posizioni senza una scelta: i valori che un cookie può portare e quello che si scrive.
     *
     * @var array<string, array{allowed: list<string>, written: string}>
     */
    private const RETIRED = [
        'black' => ['allowed' => ['off', 'on'], 'written' => 'off'],
        'accent' => ['allowed' => ['brand', 'plum', 'rose'], 'written' => 'brand'],
    ];

    /** I campi del primo cookie: un valore con almeno questi vale, con i mancanti ai predefiniti. */
    private const PARTS_AT_LEAST = 4;

    /** Un anno: il cookie non concede niente a chi lo ruba. */
    public const LIFETIME_SECONDS = 31536000;

    /**
     * I valori ammessi per campo, nell'ordine del cookie e del modulo.
     *
     * @var array<string, list<string>>
     */
    public const VALUES = [
        self::THEME => [self::THEME_SYSTEM, self::THEME_LIGHT, self::THEME_DARK],
        self::CONTRAST => [self::CONTRAST_NORMAL, self::CONTRAST_HIGH],
        self::EFFECTS => [self::EFFECTS_AUTO, self::EFFECTS_FULL, self::EFFECTS_REDUCED],
        self::DENSITY => [self::DENSITY_COMFORTABLE, self::DENSITY_COMPACT],
        self::PRIVACY => [self::PRIVACY_OFF, self::PRIVACY_ON],
    ];

    /**
     * I campi che seguono la persona nel profilo.
     *
     * @var list<string>
     */
    public const PROFILE_FIELDS = [self::THEME];

    /**
     * L'ordine dei campi nel modulo; ci sono tutti, perché un invio non azzeri quello che non mostra.
     *
     * @var list<string>
     */
    public const FORM_ORDER = [self::THEME, self::CONTRAST, self::EFFECTS, self::DENSITY, self::PRIVACY];

    /**
     * I predefiniti: quello che il dispositivo preferisce, importi in chiaro.
     *
     * @var array<string, string>
     */
    public const FALLBACK = [
        self::THEME => self::THEME_SYSTEM,
        self::CONTRAST => self::CONTRAST_NORMAL,
        self::EFFECTS => self::EFFECTS_AUTO,
        self::DENSITY => self::DENSITY_COMFORTABLE,
        self::PRIVACY => self::PRIVACY_OFF,
    ];

    /**
     * Le preferenze di chi non ha ancora scelto niente.
     *
     * @return array<string, string>
     */
    public static function fallback(): array
    {
        return self::FALLBACK;
    }

    /**
     * Le preferenze del cookie, oppure null se non ce ne sono di utilizzabili: allora si legge il profilo.
     *
     * @param array<string, mixed> $cookies
     * @return array<string, string>|null
     */
    public static function presented(array $cookies): ?array
    {
        $value = $cookies[self::COOKIE] ?? null;

        if (!is_string($value)) {
            return null;
        }

        $parts = explode(self::SEPARATOR, $value);

        if (count($parts) < self::PARTS_AT_LEAST || count($parts) > count(self::LAYOUT)) {
            return null;
        }

        $chosen = [];

        foreach (self::LAYOUT as $index => $field) {
            $part = $parts[$index] ?? null;

            if (isset(self::RETIRED[$field])) {
                if ($part !== null && !in_array($part, self::RETIRED[$field]['allowed'], true)) {
                    return null;
                }

                continue;
            }

            if ($part === null) {
                $chosen[$field] = self::FALLBACK[$field];

                continue;
            }

            if (!in_array($part, self::VALUES[$field], true)) {
                return null;
            }

            $chosen[$field] = $part;
        }

        return $chosen;
    }

    /**
     * Le preferenze per questa pagina: quelle del cookie, altrimenti i predefiniti.
     *
     * @param array<string, mixed> $cookies
     * @return array<string, string>
     */
    public static function of(array $cookies): array
    {
        return self::presented($cookies) ?? self::FALLBACK;
    }

    /**
     * Le preferenze di un invio, ripulite: un campo assente o sconosciuto torna al predefinito.
     *
     * @param array<string, mixed> $form
     * @return array<string, string>
     */
    public static function chosen(array $form): array
    {
        $chosen = [];

        foreach (self::VALUES as $field => $allowed) {
            $value = $form[$field] ?? null;
            $chosen[$field] = is_string($value) && in_array($value, $allowed, true)
                ? $value
                : self::FALLBACK[$field];
        }

        return $chosen;
    }

    /**
     * Le preferenze con un campo sostituito.
     *
     * @param array<string, string> $preferences
     * @return array<string, string>
     */
    public static function with(array $preferences, string $field, string $value): array
    {
        $allowed = self::VALUES[$field] ?? [];
        $preferences[$field] = in_array($value, $allowed, true) ? $value : self::FALLBACK[$field];

        return $preferences;
    }

    /**
     * Le preferenze con i gusti del profilo; un valore che il profilo non ha resta al predefinito.
     *
     * @param array<string, string> $preferences
     * @param array<string, string> $profile
     * @return array<string, string>
     */
    public static function withProfile(array $preferences, array $profile): array
    {
        foreach (self::PROFILE_FIELDS as $field) {
            $preferences = self::with($preferences, $field, (string) ($profile[$field] ?? ''));
        }

        return $preferences;
    }

    /**
     * Il valore da scrivere nel cookie.
     *
     * @param array<string, string> $preferences
     */
    public static function value(array $preferences): string
    {
        $parts = [];

        foreach (self::LAYOUT as $field) {
            if (isset(self::RETIRED[$field])) {
                $parts[] = self::RETIRED[$field]['written'];

                continue;
            }

            $value = $preferences[$field] ?? self::FALLBACK[$field];
            $parts[] = in_array($value, self::VALUES[$field], true) ? $value : self::FALLBACK[$field];
        }

        return implode(self::SEPARATOR, $parts);
    }

    /**
     * Gli attributi dell'elemento radice, già codificati e sempre tutti presenti.
     *
     * @param array<string, string> $preferences
     */
    public static function attributes(array $preferences, string $language = Language::DEFAULT): string
    {
        $language = Language::normalise($language);
        $markup = ' lang="' . htmlspecialchars($language, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"'
            . ' dir="' . htmlspecialchars(Language::direction($language), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';

        foreach (self::VALUES as $field => $allowed) {
            $value = $preferences[$field] ?? self::FALLBACK[$field];

            if (!in_array($value, $allowed, true)) {
                $value = self::FALLBACK[$field];
            }

            $markup .= ' data-' . $field . '="'
                . htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
        }

        return $markup;
    }

    /** Le chiavi del catalogo dei due pulsanti del tema. */
    public const TOGGLE_TO_DARK = 'shell.theme.toDark';
    public const TOGGLE_TO_DARK_HINT = 'shell.theme.toDark.hint';
    public const TOGGLE_TO_LIGHT = 'shell.theme.toLight';
    public const TOGGLE_TO_LIGHT_HINT = 'shell.theme.toLight.hint';

    /**
     * Il comando del tema nella barra alta, oppure null dove nessuno è entrato.
     *
     * È un modulo verso il salvataggio dell'aspetto: porta il tema voluto e le altre scelte com'erano, lette
     * dall'elemento radice. I pulsanti sono due, uno per verso, perché senza script la pagina non sa quale tema
     * sta mostrando il dispositivo.
     *
     * @param string $root gli attributi dell'elemento radice
     * @param array{token: string, tokenField: string}|null $proof
     * @return array{path: string, token: string, tokenField: string, field: string, kept: array<string, string>, buttons: list<array{value: string, shown: string, label: string, title: string}>}|null
     */
    public static function toggle(string $root, ?array $proof): ?array
    {
        if ($proof === null) {
            return null;
        }

        $current = self::rootAttributes($root);
        $kept = self::chosen($current);
        unset($kept[self::THEME]);
        $text = Text::catalog($current['lang'] ?? Language::DEFAULT);

        return [
            'path' => Routes::SETTINGS_APPEARANCE,
            'token' => $proof['token'],
            'tokenField' => $proof['tokenField'],
            'field' => self::THEME,
            'kept' => $kept,
            'buttons' => [
                [
                    'value' => self::THEME_DARK,
                    'shown' => self::THEME_LIGHT,
                    'label' => $text[self::TOGGLE_TO_DARK] ?? self::TOGGLE_TO_DARK,
                    'title' => $text[self::TOGGLE_TO_DARK_HINT] ?? self::TOGGLE_TO_DARK_HINT,
                ],
                [
                    'value' => self::THEME_LIGHT,
                    'shown' => self::THEME_DARK,
                    'label' => $text[self::TOGGLE_TO_LIGHT] ?? self::TOGGLE_TO_LIGHT,
                    'title' => $text[self::TOGGLE_TO_LIGHT_HINT] ?? self::TOGGLE_TO_LIGHT_HINT,
                ],
            ],
        ];
    }

    /**
     * Gli attributi dell'elemento radice per nome, l'inverso di attributes().
     *
     * @return array<string, string>
     */
    public static function rootAttributes(string $root): array
    {
        $found = [];
        preg_match_all('/\s(?:data-)?([a-z]+)="([^"]*)"/', $root, $pairs, PREG_SET_ORDER);

        foreach ($pairs as $pair) {
            $found[$pair[1]] = html_entity_decode($pair[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        return $found;
    }

    /**
     * Il tema scelto dalla persona, oppure null quando decide il dispositivo: serve a dipingere giusto fin dal primo istante.
     */
    public static function forcedTheme(string $root): ?string
    {
        $theme = self::rootAttributes($root)[self::THEME] ?? self::THEME_SYSTEM;

        return $theme === self::THEME_LIGHT || $theme === self::THEME_DARK ? $theme : null;
    }

    /**
     * Le opzioni del cookie: viaggia anche con le navigazioni da altre origini, così un collegamento nella posta
     * non fa lampeggiare la pagina. Non autentica nessuno.
     *
     * @return array<string, mixed>
     */
    public static function options(int $expiry): array
    {
        return array_merge(SessionCookie::options($expiry), ['samesite' => 'Lax']);
    }
}
