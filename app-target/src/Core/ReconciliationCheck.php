<?php
declare(strict_types=1);

namespace Wf\Core;

/** I controlli della riconciliazione, nell'ordine in cui si eseguono. */
enum ReconciliationCheck: string
{
    case ForeignAccount = 'movement.account';
    case AmountHistory = 'movement.amount';
    case ExpiredSession = 'session.expiry';
    case OrphanCache = 'cache.orphan';
}
