<?php
declare(strict_types=1);

namespace Wf\Core;

/** L'operazione è in conflitto con lo stato attuale, per una modifica concorrente o un doppione: 409. */
final class ConflictError extends AppError
{
    public const CATEGORY = ErrorCategory::Conflict->value;
}
