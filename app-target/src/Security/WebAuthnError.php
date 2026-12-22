<?php
declare(strict_types=1);

namespace Wf\Security;

use RuntimeException;

/**
 * Quello che si presenta come chiave di un dispositivo e non lo è.
 *
 * Chi la riceve rifiuta e scrive la ragione nel registro, senza confonderla con un guasto del codice.
 */
final class WebAuthnError extends RuntimeException
{
    /** Il codice della chiave che sembra copiata: firma buona e contatore fermo. */
    public const CLONE = 1;
}
