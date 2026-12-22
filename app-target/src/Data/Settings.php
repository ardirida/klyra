<?php
declare(strict_types=1);

namespace Wf\Data;

use RuntimeException;
use Wf\Domain\Money;
use Wf\Security\Permissions;

/**
 * I parametri con cui uno spazio calcola: reddito, mensilità, inflazione, rendimento, fondo di emergenza e valuta.
 *
 * Appartengono allo spazio e non alla persona; se la riga manca valgono i predefiniti della colonna.
 */
final class Settings extends WorkspaceRepository
{
    /** Le mensilità predefinite, come la colonna. */
    public const PAYMENTS = 12;

    /** I mesi di spese essenziali del fondo di emergenza, come la colonna. */
    public const FUND_MONTHS = 12;

    /** Il rendimento annuo predefinito in punti base, come la colonna. */
    public const RETURN_BP = 700;

    /** Il reddito massimo in centesimi, perché i calcoli restino nel tipo intero. */
    public const MAX_INCOME_CENTS = 100000000000;

    /** Le mensilità ammesse. */
    public const MIN_PAYMENTS = 1;
    public const MAX_PAYMENTS = 14;

    /** I mesi massimi del fondo di emergenza; zero vuol dire non deciso. */
    public const MAX_FUND_MONTHS = 60;

    /** Il rendimento annuo massimo in punti base, contro un numero digitato per sbaglio. */
    public const MAX_RETURN_BP = 5000;

    /**
     * La riga delle impostazioni, letta una volta per deposito e svuotata a ogni scrittura.
     *
     * @var array<string, mixed>|null
     */
    private ?array $stored = null;

    /** Se la riga è già stata cercata, anche senza trovarla. */
    private bool $fetched = false;

    /** La valuta in cui si legge il patrimonio; un valore illeggibile torna al predefinito. */
    public function currency(): string
    {
        $this->permit(Permissions::SETTINGS_READ);

        $row = $this->row();
        $stored = $row === null ? null : Money::currency((string) $row['currency']);

        return $stored ?? Money::DEFAULT_CURRENCY;
    }

    /**
     * Reddito, mensilità, mesi del fondo e revisione della riga; senza riga i predefiniti e revisione null.
     *
     * @return array{income: int, payments: int, months: int, version: ?int}
     */
    public function plan(): array
    {
        $this->permit(Permissions::SETTINGS_READ);

        $row = $this->row();

        if ($row === null) {
            return ['income' => 0, 'payments' => self::PAYMENTS, 'months' => self::FUND_MONTHS, 'version' => null];
        }

        return [
            'income' => (int) $row['net_income_cents'],
            'payments' => (int) $row['payments_per_year'],
            'months' => (int) $row['emergency_fund_months'],
            'version' => (int) $row['version'],
        ];
    }

    /** Il rendimento atteso in punti base all'anno: un'ipotesi, non una misura. */
    public function expectedReturn(): int
    {
        $this->permit(Permissions::SETTINGS_READ);

        $row = $this->row();

        return $row === null ? self::RETURN_BP : (int) $row['return_bp'];
    }

    /**
     * La riga delle impostazioni dello spazio, letta una volta sola per richiesta.
     *
     * @return array<string, mixed>|null
     */
    private function row(): ?array
    {
        if (!$this->fetched) {
            $this->stored = $this->first(
                'SELECT currency, net_income_cents, payments_per_year, emergency_fund_months, return_bp, version'
                . ' FROM wf_settings_own WHERE workspace_id = :owner LIMIT 1',
            );
            $this->fetched = true;
        }

        return $this->stored;
    }

    /**
     * Scrive insieme i parametri del piano, creando la riga se manca.
     *
     * @throws RuntimeException se un valore è fuori dai limiti della colonna
     * @throws \Wf\Core\ConflictError se la riga è cambiata o è stata creata nel frattempo
     */
    public function savePlan(int $income, int $payments, int $months, int $returnBp, string $currency, ?int $version): void
    {
        $this->permit(Permissions::SETTINGS_WRITE);

        $this->stored = null;
        $this->fetched = false;

        $bounds = [
            'reddito' => [$income, 0, self::MAX_INCOME_CENTS],
            'mensilità' => [$payments, self::MIN_PAYMENTS, self::MAX_PAYMENTS],
            'mesi di fondo' => [$months, 0, self::MAX_FUND_MONTHS],
            'rendimento' => [$returnBp, 0, self::MAX_RETURN_BP],
        ];

        foreach ($bounds as $name => [$value, $low, $high]) {
            if ($value < $low || $value > $high) {
                throw new RuntimeException('Valore fuori dagli estremi dichiarati per ' . $name . ': ' . $value . '.');
            }
        }

        $values = [
            'income' => $income,
            'payments' => $payments,
            'months' => $months,
            'yield' => $returnBp,
            'money' => $currency,
        ];

        if ($version === null) {
            $this->sweep(
                'INSERT INTO wf_settings_own'
                . ' (workspace_id, net_income_cents, payments_per_year, emergency_fund_months, return_bp, currency)'
                . ' VALUES (:owner, :income, :payments, :months, :yield, :money)',
                $values,
            );

            return;
        }

        $this->revise(
            'UPDATE wf_settings_own SET net_income_cents = :income, payments_per_year = :payments,'
            . ' emergency_fund_months = :months, return_bp = :yield, currency = :money, version = version + 1'
            . ' WHERE workspace_id = :owner AND version = :version',
            $values,
            $version,
            fn (): ?int => $this->versionOf(),
        );
    }

    /** La revisione attuale della riga, o null se non c'è. */
    private function versionOf(): ?int
    {
        $row = $this->first('SELECT version FROM wf_settings_own WHERE workspace_id = :owner LIMIT 1');

        return $row === null ? null : (int) $row['version'];
    }
}
