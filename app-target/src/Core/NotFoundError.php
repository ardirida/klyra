<?php
declare(strict_types=1);

namespace Wf\Core;

/** La risorsa non esiste: 404. È anche la risposta data per ForbiddenError. */
final class NotFoundError extends AppError
{
    public const CATEGORY = ErrorCategory::Missing->value;
}
