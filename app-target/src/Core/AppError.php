<?php
declare(strict_types=1);

namespace Wf\Core;

use RuntimeException;

/**
 * Radice degli errori attesi: ognuno ha la sua risposta in ErrorHandler, il resto è un difetto e dà 500.
 * La categoria è una parola stabile e non il nome della classe, perché finisce nel registro.
 */
abstract class AppError extends RuntimeException
{
    /** Sovrascritta da ogni sottoclasse. */
    public const CATEGORY = ErrorCategory::App->value;

    /** La categoria dell'errore, che decide lo stato della risposta e la pagina da mostrare. */
    public function category(): string
    {
        return static::CATEGORY;
    }
}
