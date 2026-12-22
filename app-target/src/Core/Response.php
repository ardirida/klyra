<?php
declare(strict_types=1);

namespace Wf\Core;

/**
 * Una risposta HTTP: stato, tipo di contenuto e corpo. Gli header partono solo da send.
 * Una pagina può partire in due tempi: stream manda prima la testa.
 *
 * @markup body, prologue
 */
final class Response
{
    /** L'intestazione che dice a nginx di non trattenere la risposta. */
    private const UNBUFFERED = 'X-Accel-Buffering: no';

    /** La conservazione di una risposta con i dati di una persona: nessuna copia. È il predefinito. */
    public const NO_STORE = 'no-store, private';

    /** La conservazione di una pagina senza dati personali: si riusa solo dopo aver chiesto se è cambiata. */
    public const REVALIDATE = 'no-cache, private';

    /** 200 OK (RFC 9110). */
    public const STATUS_OK = 200;

    /** 204 No Content (RFC 9110). */
    public const STATUS_NO_CONTENT = 204;

    /** 301 Moved Permanently (RFC 9110). */
    public const STATUS_MOVED_PERMANENTLY = 301;

    /** 303 See Other (RFC 9110). */
    public const STATUS_SEE_OTHER = 303;

    /** 304 Not Modified (RFC 9110). */
    public const STATUS_NOT_MODIFIED = 304;

    /** 400 Bad Request (RFC 9110). */
    public const STATUS_BAD_REQUEST = 400;

    /** 401 Unauthorized (RFC 9110). */
    public const STATUS_UNAUTHORIZED = 401;

    /** 403 Forbidden (RFC 9110). */
    public const STATUS_FORBIDDEN = 403;

    /** 404 Not Found (RFC 9110). */
    public const STATUS_NOT_FOUND = 404;

    /** 405 Method Not Allowed (RFC 9110). */
    public const STATUS_METHOD_NOT_ALLOWED = 405;

    /** 409 Conflict (RFC 9110). */
    public const STATUS_CONFLICT = 409;

    /** 410 Gone (RFC 9110). */
    public const STATUS_GONE = 410;

    /** 422 Unprocessable Content (RFC 9110). */
    public const STATUS_UNPROCESSABLE_CONTENT = 422;

    /** 429 Too Many Requests (RFC 9110). */
    public const STATUS_TOO_MANY_REQUESTS = 429;

    /** 500 Internal Server Error (RFC 9110). */
    public const STATUS_INTERNAL_SERVER_ERROR = 500;

    /** 503 Service Unavailable (RFC 9110). */
    public const STATUS_SERVICE_UNAVAILABLE = 503;

    /** La conservazione che la risposta dichiara: NO_STORE di norma, REVALIDATE dove è concessa. */
    private readonly string $cache;

    /** Il validatore della risposta (ETag), oppure null se non ne ha uno. */
    private readonly ?string $validator;

    /** @var \Closure(): void|null chi scrive il corpo sull'uscita man mano, al posto del corpo già composto */
    private readonly ?\Closure $writer;

    /**
     * Una risposta intera: stato, tipo, corpo, intestazioni e ciò che serve a spedirla.
     *
     * @param array<string, string> $headers
     * @param array{cache?: string, validator?: ?string, writer?: ?\Closure} $delivery
     */
    private function __construct(
        private readonly int $status,
        private readonly string $type,
        private readonly string $body,
        private readonly array $headers = [],
        array $delivery = [],
    ) {
        $this->cache = $delivery['cache'] ?? self::NO_STORE;
        $this->validator = $delivery['validator'] ?? null;
        $this->writer = $delivery['writer'] ?? null;
    }

    /**
     * Gli header in più sono quelli che il codice rende obbligatori.
     *
     * @param array<string, string> $headers
     */
    public static function html(int $status, string $body, array $headers = []): self
    {
        return new self($status, 'text/html; charset=utf-8', $body, $headers);
    }

    /**
     * Una redirezione senza corpo, verso una destinazione già costruita, con il percorso di base.
     *
     * @param array<string, string> $headers
     */
    public static function redirect(int $status, string $target, array $headers = []): self
    {
        return new self($status, 'text/html; charset=utf-8', '', ['Location' => Url::to($target)] + $headers);
    }

    /**
     * Una risposta in JSON per un programma, come un invio in corso.
     *
     * @param array<string, mixed>  $payload
     * @param array<string, string> $headers
     */
    public static function json(int $status, array $payload, array $headers = []): self
    {
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return new self($status, 'application/json; charset=utf-8', $body, $headers);
    }

    /**
     * La stessa risposta con qualche intestazione in più; a parità di nome vincono le nuove.
     *
     * @param array<string, string> $headers
     */
    public function withHeaders(array $headers): self
    {
        if ($headers === []) {
            return $this;
        }

        return new self($this->status, $this->type, $this->body, $headers + $this->headers, [
            'cache' => $this->cache,
            'validator' => $this->validator,
        ]);
    }

    /** Una parola sola, o niente: per la sonda di vita e per il punto di raccolta. */
    public static function text(int $status, string $body): self
    {
        return new self($status, 'text/plain; charset=utf-8', $body);
    }

    /** Un file da salvare, con un nome che viene dal codice e mai dalla richiesta. */
    public static function download(string $name, string $type, string $body): self
    {
        if (preg_match('/^[A-Za-z0-9._-]{1,64}$/', $name) !== 1) {
            throw new \RuntimeException('Nome di file non nella forma dichiarata: ' . $name . '.');
        }

        return new self(self::STATUS_OK, $type, $body, [
            'Content-Disposition' => 'attachment; filename="' . $name . '"',
        ]);
    }

    /**
     * Un file da scaricare scritto man mano, per non tenere i dati più volte in memoria.
     *
     * @param \Closure(): void $writer
     */
    public static function streamed(string $name, string $type, \Closure $writer): self
    {
        if (preg_match('/^[A-Za-z0-9._-]{1,64}$/', $name) !== 1) {
            throw new \RuntimeException('Nome di file non nella forma dichiarata: ' . $name . '.');
        }

        return new self(self::STATUS_OK, $type, '', [
            'Content-Disposition' => 'attachment; filename="' . $name . '"',
            'X-Accel-Buffering' => 'no',
        ], ['cache' => self::NO_STORE, 'writer' => $writer]);
    }


    /**
     * Una pagina senza dati personali, con l'impronta del corpo come validatore.
     *
     * @param array<string, string> $headers
     */
    public static function revalidated(int $status, string $body, array $headers = []): self
    {
        return new self(
            $status,
            'text/html; charset=utf-8',
            $body,
            $headers,
            ['cache' => self::REVALIDATE, 'validator' => '"' . hash('sha256', $body) . '"'],
        );
    }

    /** Se il validatore dichiarato dal client è ancora quello buono. Pura. */
    public static function matches(?string $declared, ?string $validator): bool
    {
        if ($declared === null || $validator === null) {
            return false;
        }

        foreach (explode(',', $declared) as $candidate) {
            $candidate = trim($candidate);

            if ($candidate === '*') {
                return true;
            }

            if (str_starts_with($candidate, 'W/')) {
                $candidate = substr($candidate, 2);
            }

            if ($candidate === $validator) {
                return true;
            }
        }

        return false;
    }

    /**
     * Manda un cookie adesso, dal solo punto da cui partono gli header.
     *
     * @param array<string, bool|int|string> $options
     */
    public static function cookie(string $name, string $value, array $options): void
    {
        setcookie($name, $value, $options);
    }

    /** Manda subito la testa del documento di una pagina; una seconda chiamata non fa niente. */
    public static function stream(string $prologue, SecurityHeaders $security): void
    {
        if (headers_sent()) {
            return;
        }

        http_response_code(self::STATUS_OK);
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: ' . self::NO_STORE);
        header(self::UNBUFFERED);
        $security->send();

        echo $prologue;

        while (ob_get_level() > 0) {
            ob_end_flush();
        }

        flush();
    }

    /** Se la testa del documento è già partita; dalla riga di comando no. */
    public static function streaming(): bool
    {
        return PHP_SAPI !== 'cli' && headers_sent();
    }

    /** Manda la risposta, con protezioni e conservazione per ultime, e restituisce il codice. */
    public function send(SecurityHeaders $security, ?string $declared = null): int
    {
        $unchanged = self::matches($declared, $this->validator);

        if (headers_sent() && (!str_starts_with($this->type, 'text/html') || isset($this->headers['Location']))) {
            throw new \LogicException('Risposta che non è una pagina dopo che la testa del documento è partita.');
        }

        if (!headers_sent()) {
            http_response_code($unchanged ? self::STATUS_NOT_MODIFIED : $this->status);

            if (!$unchanged) {
                header('Content-Type: ' . $this->type);
            }

            header('Cache-Control: ' . $this->cache);

            if ($this->validator !== null) {
                header('ETag: ' . $this->validator);
            }

            foreach ($this->headers as $name => $value) {
                header($name . ': ' . $value);
            }

            $security->send();
        }

        if ($this->writer !== null) {
            while (ob_get_level() > 0) {
                ob_end_flush();
            }

            ($this->writer)();

            return $this->status;
        }

        if (!$unchanged) {
            echo $this->body;
        }

        return $unchanged ? self::STATUS_NOT_MODIFIED : $this->status;
    }

    /**
     * Esegue una vista e ne restituisce l'output; se si ferma a metà chiude comunque il suo buffer.
     *
     * @param array<string, mixed> $data
     */
    public static function view(string $file, array $data): string
    {
        $run = static function (string $file, array $data): string {
            ob_start();

            try {
                require $file;
            } catch (\Throwable $error) {
                ob_end_clean();

                throw $error;
            }

            return (string) ob_get_clean();
        };

        return $run($file, $data);
    }

    /** La sigla del contenuto, con cui il browser chiede se la sua copia è ancora buona; null se non ce n'è una. */
    public function validator(): ?string
    {
        return $this->validator;
    }

    /** Il codice di stato con cui la risposta partirà. */
    public function status(): int
    {
        return $this->status;
    }
}
