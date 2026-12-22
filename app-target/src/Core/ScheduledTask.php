<?php
declare(strict_types=1);

namespace Wf\Core;

/**
 * Le attività periodiche, con i nomi nella stessa forma dei nomi di evento.
 */
enum ScheduledTask: string
{
    case Sessions = 'sessions.purge';
    case Tokens = 'tokens.purge';
    case Attempts = 'attempts.purge';
    case Events = 'events.purge';
    case Cache = 'cache.purge';
    case Closures = 'closures.purge';
    case ClosureReminders = 'closures.remind';
    case Signups = 'signups.purge';
    case Rotation = 'encryption.rotate';
    case Mail = 'mail.dispatch';
    case MailPurge = 'mail.purge';
    case Reconcile = 'divergences.count';
    case Trash = 'trash.purge';
    case Metrics = 'metrics.purge';
    case Violations = 'violations.purge';
    case Deviations = 'metrics.deviations';
    case Signals = 'security.signals';
    case Projections = 'projections.compute';
    case Seal = 'audit.seal';
    case Wealth = 'wealth.record';
}
