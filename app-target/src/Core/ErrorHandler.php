<?php
declare(strict_types=1);

namespace Wf\Core;

use Closure;
use ErrorException;
use Throwable;

/**
 * Il gestore centrale degli errori: un fallimento diventa una risposta e una riga di registro.
 * All'utente non escono mai tracce né percorsi.
 */
final class ErrorHandler
{
    /** La categoria di ciò che non è un fallimento previsto: un difetto di programmazione. */
    public const DEFECT = ErrorCategory::Defect->value;

    /** La categoria della configurazione assente o non conforme allo schema. */
    public const CONFIG = ErrorCategory::Config->value;

    /** Categoria verso codice HTTP nominale, quello del registro; il client vede quello di CLIENT_STATUS. */
    public const STATUS = [
        ValidationError::CATEGORY => 422,
        ConflictError::CATEGORY => 409,
        ForbiddenError::CATEGORY => 403,
        PermissionError::CATEGORY => 403,
        NotFoundError::CATEGORY => 404,
        DependencyError::CATEGORY => 503,
        self::CONFIG => 500,
        self::DEFECT => 500,
    ];

    /** Il permesso negato esce come risorsa assente, per non rivelare quali identificativi esistono. */
    public const CLIENT_STATUS = [403 => 404];

    /** Le categorie che escono con il proprio codice anche dove la sostituzione lo cambierebbe. */
    public const UNMASKED = [PermissionError::CATEGORY];

    /** Categoria verso livello di registro, oppure null per nessuna riga, come per la validazione. */
    public const LEVEL = [
        ValidationError::CATEGORY => null,
        ConflictError::CATEGORY => Logger::WARNING,
        ForbiddenError::CATEGORY => Logger::WARNING,
        PermissionError::CATEGORY => Logger::WARNING,
        NotFoundError::CATEGORY => Logger::WARNING,
        DependencyError::CATEGORY => Logger::ERROR,
        self::CONFIG => Logger::ERROR,
        self::DEFECT => Logger::ERROR,
    ];

    /** Da questo codice in su la pagina mostra l'identificatore di correlazione. */
    public const SHOW_CORRELATION_FROM = 500;

    private bool $handling = false;

    /** Il codice della risposta che questo gestore ha mandato, se ne ha mandata una. */
    private ?int $handled = null;

    /**
     * Riceve il registro, la radice del codice e chi sa comporre la pagina d'errore.
     *
     * @param Closure(Throwable, int, string|null, array<string, string>): Response $page costruisce la pagina
     */
    public function __construct(
        private readonly Logger $logger,
        private readonly string $appRoot,
        private readonly Closure $page,
        private readonly SecurityHeaders $security,
    ) {
    }

    /** Il codice con cui questo gestore ha risposto, oppure null. */
    public function handledStatus(): ?int
    {
        return $this->handled;
    }

    /** Registra i tre agganci e spegne la stampa degli errori. */
    public function activate(): void
    {
        ini_set('display_errors', '0');
        ini_set('display_startup_errors', '0');
        ini_set('log_errors', '1');

        set_exception_handler(function (Throwable $error): void {
            $this->handle($error);
        });

        set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
            if ((error_reporting() & $severity) === 0) {
                return false;
            }

            throw new ErrorException($message, 0, $severity, $file, $line);
        });

        register_shutdown_function(function (): void {
            $last = error_get_last();
            if ($last === null || (($last['type'] ?? 0) & (E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR)) === 0) {
                return;
            }

            $this->handle(new ErrorException(
                $last['message'],
                0,
                $last['type'],
                $last['file'],
                $last['line'],
            ));
        });
    }

    /** Registra il fallimento e invia la risposta; una seconda chiamata non fa nulla. */
    public function handle(Throwable $error): void
    {
        if ($this->handling) {
            return;
        }
        $this->handling = true;

        $category = self::categoryOf($error);
        $status = self::STATUS[$category] ?? Response::STATUS_INTERNAL_SERVER_ERROR;
        $level = self::levelOf($category);
        $this->handled = self::clientStatusOf($category, $status);

        if ($level !== null) {
            $this->logger->write(
                $level,
                'error.' . $category,
                'failure',
                self::detailOf($error, $this->appRoot),
            );
        }

        $clientStatus = self::clientStatusOf($category, $status);
        $correlation = $clientStatus >= self::SHOW_CORRELATION_FROM ? $this->logger->correlation() : null;

        $headers = $error instanceof DependencyError
            ? ['Retry-After' => (string) CircuitBreaker::OPEN_SECONDS]
            : [];

        try {
            ($this->page)($error, $clientStatus, $correlation, $headers)->send($this->security);
        } catch (Throwable $whileRendering) {
            $this->logger->write(
                Logger::ERROR,
                'error.render',
                'failure',
                self::detailOf($whileRendering, $this->appRoot),
            );

            if (!headers_sent()) {
                http_response_code($clientStatus);
                $this->security->send();
            }
        }
    }

    /** La categoria di un fallimento, una parola stabile; il resto è un difetto di programmazione. */
    public static function categoryOf(Throwable $error): string
    {
        if ($error instanceof AppError) {
            return $error->category();
        }

        if ($error instanceof InvalidConfig) {
            return self::CONFIG;
        }

        return self::DEFECT;
    }

    /** Il livello di registro di una categoria, oppure null; una categoria imprevista prende il più severo. Pura. */
    public static function levelOf(string $category): ?string
    {
        return array_key_exists($category, self::LEVEL) ? self::LEVEL[$category] : Logger::ERROR;
    }

    /** Il codice che il client riceve davvero, dopo le sostituzioni dichiarate. */
    public static function clientStatus(int $status): int
    {
        return self::CLIENT_STATUS[$status] ?? $status;
    }

    /** Il codice inviato per una categoria, dopo le sostituzioni dichiarate. Pura. */
    public static function clientStatusOf(string $category, int $status): int
    {
        return in_array($category, self::UNMASKED, true) ? $status : self::clientStatus($status);
    }

    /** Il dettaglio tecnico per il registro: classe, posizione, messaggio e una causa precedente. Pura. */
    public static function detailOf(Throwable $error, string $appRoot): string
    {
        $where = self::shorten($error->getFile(), $appRoot) . ':' . $error->getLine();

        $parts = [
            $error::class,
            'in ' . $where,
            'fingerprint=' . self::fingerprintOf($error::class, $where),
        ];

        $trace = self::traceOf($error, $appRoot);
        if ($trace !== '') {
            $parts[] = $trace;
        }

        $parts[] = $error->getMessage();

        $cause = $error->getPrevious();
        if ($cause !== null) {
            $parts[] = '<- ' . $cause::class . ': ' . $cause->getMessage();
        }

        return implode(' ', $parts);
    }

    /** Quante posizioni della traccia entrano nel dettaglio. */
    private const TRACE_FRAMES = 5;

    /** Le prime posizioni della traccia, solo file e riga e mai gli argomenti. Pura. */
    private static function traceOf(Throwable $error, string $appRoot): string
    {
        $frames = [];

        foreach ($error->getTrace() as $frame) {
            if (!isset($frame['file'], $frame['line'])) {
                continue;
            }

            $frames[] = self::shorten((string) $frame['file'], $appRoot) . ':' . (int) $frame['line'];

            if (count($frames) === self::TRACE_FRAMES) {
                break;
            }
        }

        return $frames === [] ? '' : 'via ' . implode(' < ', $frames);
    }

    /**
     * L'impronta di un difetto: classe e posizione, in sedici cifre esadecimali.
     *
     * @param string $where file e riga del lancio, già accorciati alla radice
     */
    public static function fingerprintOf(string $class, string $where): string
    {
        return substr(hash('sha256', $class . "\0" . $where), 0, 16);
    }

    /** Riduce un percorso assoluto a uno relativo alla radice dell'applicazione. */
    public static function shorten(string $file, string $appRoot): string
    {
        if ($appRoot !== '' && str_starts_with($file, $appRoot . '/')) {
            return substr($file, strlen($appRoot) + 1);
        }

        return basename($file);
    }

    /** Il codice nominale di un fallimento, quello che il log racconta. */
    public static function statusOf(Throwable $error): int
    {
        return self::STATUS[self::categoryOf($error)] ?? Response::STATUS_INTERNAL_SERVER_ERROR;
    }
}
