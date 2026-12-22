<?php
declare(strict_types=1);

namespace Wf\Core\Mail;

/**
 * I soli esiti che la domanda al sistema dei nomi sulla posta di un dominio
 * restituisce.
 */
enum Verdict: string
{
    case Delivers = 'delivers';
    case Refuses = 'refuses';
    case Unknown = 'unknown';
}
