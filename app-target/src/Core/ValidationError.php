<?php
declare(strict_types=1);

namespace Wf\Core;

/** Input rifiutato dalla validazione: 422. Porta i nomi dei campi, mai i valori, e non scrive nel registro. */
final class ValidationError extends AppError
{
    public const CATEGORY = ErrorCategory::Validation->value;

    /**
     * Riceve i campi da correggere, ciascuno con la ragione.
     *
     * @param list<string> $fields
     */
    public function __construct(private readonly array $fields, string $message = 'Input non valido.')
    {
        parent::__construct($message);
    }

    /**
     * I campi da correggere, ciascuno con la ragione.
     *
     * @return list<string>
     */
    public function fields(): array
    {
        return $this->fields;
    }
}
