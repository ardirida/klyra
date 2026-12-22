<?php
declare(strict_types=1);

namespace Wf\Data;

/** Le entità dei dati di una persona, nell'ordine di lettura. */
enum InventoryEntity: string
{
    case Accounts = 'accounts';
    case Movements = 'movements';
    case Amounts = 'amounts';
    case Labels = 'labels';
    case Goals = 'goals';
    case Scenarios = 'scenarios';
    case Loans = 'loans';
    case Wealth = 'wealth';
    case Views = 'views';
    case Consents = 'consents';
    case Events = 'events';
}
