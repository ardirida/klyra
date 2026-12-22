<?php
declare(strict_types=1);

namespace Wf\Core;

/** Il ruolo non ha il permesso che il gesto chiede: 403, detto apertamente perché non c'è niente da nascondere. */
final class PermissionError extends AppError
{
    public const CATEGORY = ErrorCategory::Permission->value;
}
