<?php
declare(strict_types=1);

namespace Wf\Domain;

/**
 * Che cosa dire a una persona delle righe del proprio registro delle azioni.
 *
 * Associa ogni evento a uno dei quattro gruppi; una prova controlla che l'elenco sia completo. Pura.
 */
final class Activity
{
    /** Il gruppo di una riga con un nome non dichiarato, come quelle dei dati vecchi. */
    public const UNKNOWN = ActivityKind::Unknown->value;

    /** Accessi, uscite e credenziali. */
    public const ACCESS = ActivityKind::Access->value;

    /** Conti, movimenti, obiettivi, scenari, finanziamenti e travasi di dati. */
    public const RECORDS = ActivityKind::Records->value;

    /** Preferenze, viste salvate e indirizzo di posta. */
    public const PREFERENCES = ActivityKind::Preferences->value;

    /** Lo spazio condiviso: membri, osservazioni e secondo consenso. */
    public const WORKSPACE = ActivityKind::Workspace->value;

    /** I quattro gruppi, nell'ordine del filtro. */
    public const KINDS = [self::ACCESS, self::RECORDS, self::PREFERENCES, self::WORKSPACE];

    /**
     * Ogni evento verso il suo gruppo, compresi i nomi dei dati vecchi.
     *
     * @var array<string, string>
     */
    public const EVENTS = [
        'login.attempt' => self::ACCESS,
        'session.login' => self::ACCESS,
        'signin.new_device' => self::ACCESS,
        'signin.impossible_travel' => self::ACCESS,
        'session.create' => self::ACCESS,
        'session.close' => self::ACCESS,
        'session.revoke' => self::ACCESS,
        'session.rotate' => self::ACCESS,
        'session.evict' => self::ACCESS,
        'session.limit' => self::ACCESS,
        'session.expire' => self::ACCESS,
        'session.timeout' => self::ACCESS,
        'session.disable' => self::ACCESS,
        'session.context' => self::ACCESS,
        'session.list' => self::ACCESS,
        'password.change' => self::ACCESS,
        'password.rehash' => self::ACCESS,
        'password.disable' => self::ACCESS,
        'password.enable' => self::ACCESS,
        'passkey.add' => self::ACCESS,
        'passkey.remove' => self::ACCESS,
        'passkey.signin' => self::ACCESS,
        'passkey.clone' => self::ACCESS,
        'api_token.create' => self::ACCESS,
        'api_token.revoke' => self::ACCESS,
        'api_token.use' => self::ACCESS,
        'api_token.deny' => self::ACCESS,
        'api_token.list' => self::ACCESS,
        'user.password_change' => self::ACCESS,
        'recovery.request' => self::ACCESS,
        'recovery.reset' => self::ACCESS,
        'totp.propose' => self::ACCESS,
        'totp.arm' => self::ACCESS,
        'totp.disarm' => self::ACCESS,
        'totp.verify' => self::ACCESS,
        'totp.recovery' => self::ACCESS,
        'totp.waive' => self::ACCESS,
        'signup.request' => self::ACCESS,
        'signup.create' => self::ACCESS,
        'signup.renew' => self::ACCESS,
        'signup.confirm' => self::ACCESS,
        'consent.grant' => self::ACCESS,
        'csrf.verify' => self::ACCESS,
        'ratelimit.block' => self::ACCESS,
        'ratelimit.clear' => self::ACCESS,
        'throttle.block' => self::ACCESS,
        'account.close' => self::ACCESS,
        'account.reopen' => self::ACCESS,
        'account.reclaim' => self::ACCESS,
        'account.remind' => self::ACCESS,
        'installation.complete' => self::ACCESS,
        'email.queue' => self::ACCESS,

        'account.create' => self::RECORDS,
        'account.update' => self::RECORDS,
        'account.archive' => self::RECORDS,
        'account.restore' => self::RECORDS,
        'account.save' => self::RECORDS,
        'account.delete' => self::RECORDS,
        'account.name_deduplicated' => self::RECORDS,
        'account.type_unmapped' => self::RECORDS,
        'recurring.create' => self::RECORDS,
        'recurring.update' => self::RECORDS,
        'recurring.suspend' => self::RECORDS,
        'recurring.resume' => self::RECORDS,
        'recurring.necessity' => self::RECORDS,
        'recurring.salary' => self::RECORDS,
        'recurring.revert' => self::RECORDS,
        'recurring.delete' => self::RECORDS,
        'recurring.restore' => self::RECORDS,
        'recurring.save' => self::RECORDS,
        'recurring.account_detached' => self::RECORDS,
        'recurring.amount_clamped' => self::RECORDS,
        'recurring.category_unmapped' => self::RECORDS,
        'goal.create' => self::RECORDS,
        'goal.update' => self::RECORDS,
        'goal.reach' => self::RECORDS,
        'goal.abandon' => self::RECORDS,
        'goal.pursue' => self::RECORDS,
        'goal.delete' => self::RECORDS,
        'goal.restore' => self::RECORDS,
        'scenario.create' => self::RECORDS,
        'scenario.update' => self::RECORDS,
        'scenario.delete' => self::RECORDS,
        'scenario.restore' => self::RECORDS,
        'loan.create' => self::RECORDS,
        'loan.update' => self::RECORDS,
        'loan.delete' => self::RECORDS,
        'loan.restore' => self::RECORDS,
        'trash.restore' => self::RECORDS,
        'movements.export' => self::RECORDS,
        'movements.import' => self::RECORDS,
        'data.export' => self::RECORDS,
        'sample.plant' => self::RECORDS,
        'sample.uproot' => self::RECORDS,

        'settings.save' => self::PREFERENCES,
        'settings.appearance' => self::PREFERENCES,
        'settings.board' => self::PREFERENCES,
        'settings.name' => self::PREFERENCES,
        'settings.income_clamped' => self::PREFERENCES,
        'settings.payments_reset' => self::PREFERENCES,
        'settings.rate_capped' => self::PREFERENCES,
        'email.change' => self::PREFERENCES,
        'view.save' => self::PREFERENCES,
        'view.forget' => self::PREFERENCES,
        'amounts.conceal' => self::PREFERENCES,
        'amounts.reveal' => self::PREFERENCES,

        'invitation.send' => self::WORKSPACE,
        'invitation.revoke' => self::WORKSPACE,
        'invitation.accept' => self::WORKSPACE,
        'member.join' => self::WORKSPACE,
        'member.role' => self::WORKSPACE,
        'member.promote' => self::WORKSPACE,
        'member.demote' => self::WORKSPACE,
        'member.request' => self::WORKSPACE,
        'member.remove' => self::WORKSPACE,
        'member.list' => self::WORKSPACE,
        'approval.request' => self::WORKSPACE,
        'approval.grant' => self::WORKSPACE,
        'approval.withdraw' => self::WORKSPACE,
        'impersonation.begin' => self::WORKSPACE,
        'impersonation.end' => self::WORKSPACE,
        'impersonation.refuse' => self::WORKSPACE,
    ];

    /**
     * Gli eventi senza soggetto, che questa pagina non mostra mai.
     *
     * @var list<string>
     */
    public const WITHOUT_SUBJECT = [
        'database.read',
        'database.slow',
        'email.reprocess',
        'email.send',
        'ratelimit.deny',
        'ratelimit.purge',
        'schedule.trigger',
        'session.purge',
        'session.signout',
        'status.probe',
        'throttle.deny',
        'throttle.shared',
        'trash.restore_many',
    ];

    /** La forma di un istante come lo consegna il database. */
    public const STAMP = '/^[0-9]{4}-[0-9]{2}-[0-9]{2} ([0-9]{2}):([0-9]{2}):[0-9]{2}$/';

    /** Il gruppo chiesto, o null: un valore sconosciuto mostra l'elenco intero. */
    public static function kind(?string $asked): ?string
    {
        return $asked !== null && in_array($asked, self::KINDS, true) ? $asked : null;
    }

    /**
     * Gli eventi di un gruppo, o null per un gruppo sconosciuto.
     *
     * @return list<string>|null
     */
    public static function namesOf(?string $kind): ?array
    {
        if (self::kind($kind) === null) {
            return null;
        }

        $names = [];

        foreach (self::EVENTS as $event => $family) {
            if ($family === $kind) {
                $names[] = $event;
            }
        }

        return $names;
    }

    /** Se l'evento è fra quelli che questa pagina sa dire. */
    public static function known(string $event): bool
    {
        return isset(self::EVENTS[$event]);
    }

    /** L'ora di un istante del database, o null se non lo è. */
    public static function clock(string $stamp): ?string
    {
        if (preg_match(self::STAMP, $stamp, $found) !== 1) {
            return null;
        }

        return $found[1] . ':' . $found[2];
    }

    /** Un estremo del filtro per data, o null se non è una data. */
    public static function boundary(?string $written): ?string
    {
        if ($written === null || $written === '') {
            return null;
        }

        return CalendarDate::valid($written) ? $written : null;
    }

    /** Se i due estremi sono al contrario: non si scambiano, si dice perché l'elenco è vuoto. */
    public static function inverted(?string $since, ?string $until): bool
    {
        if ($since === null || $until === null) {
            return false;
        }

        return !CalendarDate::notAfter($since, $until);
    }
}
