<?php
declare(strict_types=1);

namespace Wf\Core;

/**
 * Manca il permesso: 403 nel registro, ma verso il client la stessa risposta di NotFoundError,
 * così chi prova un identificativo altrui non scopre che esiste.
 */
final class ForbiddenError extends AppError
{
    public const CATEGORY = ErrorCategory::Forbidden->value;
}
