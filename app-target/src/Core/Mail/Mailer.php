<?php
declare(strict_types=1);

namespace Wf\Core\Mail;

use Wf\Core\CircuitBreaker;
use Wf\Core\Language;
use Wf\Core\Logger;

/**
 * Compone e consegna un'email. Destinatario e titolo non possono aprire intestazioni nuove.
 * Con una lettera il messaggio parte in due forme, testo e HTML, in quoted-printable.
 */
final class Mailer
{
    /** Il nome con cui la consegna entra nel registro. */
    public const EVENT = 'email.send';

    /** Le sequenze che aprirebbero un header nuovo dentro un valore. */
    private const BREAKS = ["\r", "\n", "\0"];

    /** Larghezza della colonna che conserva un indirizzo. */
    private const ADDRESS_MAX = 190;

    /** Il prefisso del separatore fra le due forme; il resto è casuale a ogni messaggio. */
    private const BOUNDARY_PREFIX = '=_klyra_';

    /** Quanti byte casuali porta il separatore. */
    private const BOUNDARY_BYTES = 12;

    private readonly Transport $transport;

    /** Riceve il mittente, il registro, l'interruttore per i guasti e la strada con cui i messaggi escono. */
    public function __construct(
        private readonly string $sender,
        private readonly Logger $logger,
        private readonly ?CircuitBreaker $breaker = null,
        ?Transport $transport = null,
        private readonly ?Letter $letter = null,
    ) {
        $this->transport = $transport ?? new SystemTransport();
    }

    /** Manda un messaggio e lascia la sua riga nel registro: null se è partito, altrimenti la causa. */
    public function send(string $to, string $subject, string $body, string $language = Language::DEFAULT, int $attempt = 1): ?string
    {
        $started = hrtime(true);

        if (!self::isAddress($to) || !self::isAddress($this->sender)) {
            return $this->report('indirizzo non utilizzabile', $attempt, $started);
        }

        if ($this->breaker !== null && $this->breaker->broken(CircuitBreaker::EMAIL)) {
            return $this->report('non tentato: interruttore aperto sulla posta', $attempt, $started);
        }

        [$type, $content] = $this->letter === null
            ? ['text/plain; charset=UTF-8', self::body($body)]
            : self::alternative($body, $this->letter->html(self::normalize($subject), $body, Language::normalise($language)));
        $headers = $this->headers($language, $type, $this->letter === null);

        try {
            $this->transport->deliver(
                $to,
                self::encodeSubject($subject),
                $content,
                $headers,
            );
        } catch (DeliveryFailure $failure) {
            $this->breaker?->failed(CircuitBreaker::EMAIL);

            return $this->report($failure->getMessage(), $attempt, $started);
        }

        $this->breaker?->succeeded(CircuitBreaker::EMAIL);

        return $this->report(null, $attempt, $started);
    }

    /** Le intestazioni del messaggio, una per riga. */
    private function headers(string $language, string $type, bool $plain): string
    {
        $headers = [
            'From' => $this->sender,
            'MIME-Version' => '1.0',
            'Content-Type' => $type,
        ];

        if ($plain) {
            $headers['Content-Transfer-Encoding'] = '8bit';
        }

        $headers['Content-Language'] = Language::normalise($language);

        $composed = '';
        foreach ($headers as $name => $value) {
            $composed .= $name . ': ' . $value . "\r\n";
        }

        return rtrim($composed, "\r\n");
    }

    /**
     * Scrive la riga di registro e restituisce la causa; la riga non porta mai il destinatario.
     *
     * @param int   $attempt il numero del tentativo, da uno
     * @param float $started l'istante di partenza, da hrtime(true)
     */
    private function report(?string $cause, int $attempt, float $started): ?string
    {
        $this->logger->write(
            $cause === null ? Logger::INFO : Logger::ERROR,
            self::EVENT,
            $cause === null ? 'success' : 'failure',
            sprintf(
                'Consegna di un messaggio: %s. Tentativo %d, %d ms.',
                $cause ?? 'consegnato al sistema di posta',
                $attempt,
                (int) round((hrtime(true) - $started) / 1000000),
            ),
        );

        return $cause;
    }

    /** Il titolo codificato per un'intestazione: porta gli accenti e non può contenere un a capo. */
    public static function encodeSubject(string $subject): string
    {
        return '=?UTF-8?B?' . base64_encode(self::normalize($subject)) . '?=';
    }

    /** Toglie le sequenze che aprirebbero un header nuovo. */
    private static function normalize(string $value): string
    {
        return str_replace(self::BREAKS, ' ', $value);
    }

    /**
     * Il messaggio nelle due forme alternative, prima il testo poi l'HTML, con un separatore casuale.
     *
     * @return array{0: string, 1: string}
     */
    public static function alternative(string $text, string $html): array
    {
        $boundary = self::BOUNDARY_PREFIX . bin2hex(random_bytes(self::BOUNDARY_BYTES));
        $part = static fn (string $type, string $content): string => '--' . $boundary . "\n"
            . 'Content-Type: ' . $type . '; charset=UTF-8' . "\n"
            . 'Content-Transfer-Encoding: quoted-printable' . "\n\n"
            . self::body(quoted_printable_encode(self::body($content))) . "\n";

        return [
            'multipart/alternative; boundary="' . $boundary . '"',
            $part('text/plain', $text) . $part('text/html', $html) . '--' . $boundary . "--\n",
        ];
    }

    /** Il corpo con gli a capo che il sistema di posta si aspetta, senza byte nulli. */
    private static function body(string $value): string
    {
        return str_replace(["\0", "\r\n", "\r"], ['', "\n", "\n"], $value);
    }

    /** Un indirizzo utilizzabile: forma giusta, dentro la colonna, niente che apra un'intestazione. */
    public static function isAddress(string $value): bool
    {
        if ($value === '' || strlen($value) > self::ADDRESS_MAX) {
            return false;
        }

        if ($value !== self::normalize($value)) {
            return false;
        }

        return filter_var($value, FILTER_VALIDATE_EMAIL) !== false;
    }
}
