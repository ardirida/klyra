<?php
declare(strict_types=1);

namespace Wf\Core;

/** Le funzioni accese che la tabella delle rotte rispetta, ognuna con il suo caso invece di un booleano. */
final class RouteSwitches
{
    /**
     * Riceve le funzioni accese, che decidono quali rotte esistono.
     *
     * @param list<RouteFeature> $on
     */
    private function __construct(private readonly array $on)
    {
    }

    /** Come nasce un'installazione: registrazioni chiuse, libreria dei componenti assente, il resto acceso. */
    public static function standard(): self
    {
        return new self([RouteFeature::Import, RouteFeature::Invitations, RouteFeature::Projections]);
    }

    /** Le funzioni che la configurazione dell'installazione accende. */
    public static function fromConfig(Config $config): self
    {
        return new self(array_values(array_filter(
            RouteFeature::cases(),
            static fn (RouteFeature $feature): bool => $config->flag($feature->configKey()),
        )));
    }

    /** Le stesse funzioni, con queste accese in più. */
    public function with(RouteFeature ...$features): self
    {
        $on = $this->on;

        foreach ($features as $feature) {
            if (!in_array($feature, $on, true)) {
                $on[] = $feature;
            }
        }

        return new self($on);
    }

    /** Le stesse funzioni, con queste spente. */
    public function without(RouteFeature ...$features): self
    {
        return new self(array_values(array_filter(
            $this->on,
            static fn (RouteFeature $feature): bool => !in_array($feature, $features, true),
        )));
    }

    /** Se la funzione è accesa. */
    public function isOn(RouteFeature $feature): bool
    {
        return in_array($feature, $this->on, true);
    }
}
