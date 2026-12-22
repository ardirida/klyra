<?php
declare(strict_types=1);

namespace Wf\Security;

/** I permessi del modello, per risorsa, in lettura e in scrittura. */
enum Permission: string
{
    case AccountsRead = 'accounts.read';
    case AccountsWrite = 'accounts.write';
    case RecurringRead = 'recurring.read';
    case RecurringWrite = 'recurring.write';
    case GoalsRead = 'goals.read';
    case GoalsWrite = 'goals.write';
    case ScenariosRead = 'scenarios.read';
    case ScenariosWrite = 'scenarios.write';
    case LoansRead = 'loans.read';
    case LoansWrite = 'loans.write';
    case SettingsRead = 'settings.read';
    case SettingsWrite = 'settings.write';
    case ExportRead = 'export.read';
    case AccountRead = 'account.read';
    case AccountWrite = 'account.write';
    case MembersRead = 'members.read';
    case MembersWrite = 'members.write';
    case OwnershipWrite = 'ownership.write';
    case ApprovalsRead = 'approvals.read';
    case ApprovalsWrite = 'approvals.write';
}
