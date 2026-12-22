<?php
declare(strict_types=1);

namespace Wf\Http;

/** Le tre cose che la ricerca trova, nell'ordine della pagina. */
enum SearchKind: string
{
    case Accounts = 'accounts';
    case Movements = 'movements';
    case Goals = 'goals';
}
