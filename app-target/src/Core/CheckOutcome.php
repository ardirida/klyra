<?php
declare(strict_types=1);

namespace Wf\Core;

/** Esito di un controllo dell'ambiente: soddisfatto, non soddisfatto, non eseguibile qui. */
enum CheckOutcome: string
{
    case Pass = 'pass';
    case Fail = 'fail';
    case Unknown = 'unknown';
}
