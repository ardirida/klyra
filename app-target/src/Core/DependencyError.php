<?php
declare(strict_types=1);

namespace Wf\Core;

/** Una dipendenza non risponde, come il database o la posta: 503, e si può riprovare. */
final class DependencyError extends AppError
{
    public const CATEGORY = ErrorCategory::Dependency->value;
}
