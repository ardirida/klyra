<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\Core\Cache\Chain;
use Wf\Core\Cache\FileStore;
use Wf\Core\Cache\MemoryStore;
use Wf\Core\Cache\SharedClient;
use Wf\Core\Cache\SharedStore;
use Wf\Core\CircuitBreaker;
use Wf\Core\Config;
use Wf\Core\ConfigSchema;
use Wf\Core\FileCache;
use Wf\Core\Logger;
use Wf\Core\Release;
use Wf\Core\Scheduled;
use Wf\Core\Slowest;
use Wf\Core\Secrets;
use Wf\View\Text;

/**
 * Le dipendenze di ogni esecuzione, montate una volta per richiesta o comando.
 * Qui non si apre niente: ogni connessione o file nasce alla prima chiamata.
 */
final class Composition
{
    /** Dove stanno gli schemi di ingresso delle rotte, scritto in un posto solo. */
    public static function schemas(string $appRoot): string
    {
        return $appRoot . '/src/Http/schemas';
    }

    /**
     * Tutto ciò che serve all'esecuzione, costruito al più una volta.
     * L'istante viene dalla richiesta, così tutta l'esecuzione vede lo stesso momento.
     *
     * @param array{config: Config, secrets: Secrets, logger: Logger, release: ?Release, text: Text} $boot
     * @param list<array<string, mixed>> $routes
     * @param array<string, mixed> $request
     */
    public static function context(string $appRoot, array $boot, array $routes, array $request): Context
    {
        $now = (int) $request['now'];
        $config = $boot['config'];
        $logger = $boot['logger'];

        $breaker = new CircuitBreaker($appRoot . '/var/cache', $logger, $now);

        $shared = self::sharedClient($config, $logger, $breaker);
        $cache = self::cache($appRoot, $shared, $logger, $breaker);

        $scheduled = new Scheduled($appRoot . '/var/run', $logger);

        $slowest = new Slowest($appRoot . '/var/cache', $logger, $now);

        return new Context(
            $boot,
            [
                'cache' => $cache,
                'shared' => $shared,
                'scheduled' => $scheduled,
                'breaker' => $breaker,
                'slowest' => $slowest,
            ],
            $routes,
            self::schemas($appRoot),
            $request,
        );
    }

    /** Il cliente del deposito condiviso, dichiarato ma non ancora aperto. */
    private static function sharedClient(Config $config, Logger $logger, CircuitBreaker $breaker): SharedClient
    {
        return new SharedClient(
            [
                'host' => $config->text(ConfigSchema::CACHE_SHARED_HOST),
                'port' => $config->number(ConfigSchema::CACHE_SHARED_PORT),
                'timeoutSeconds' => $config->number(ConfigSchema::CACHE_SHARED_TIMEOUT_SECONDS),
                'password' => $config->text(ConfigSchema::CACHE_SHARED_PASSWORD),
            ],
            $config->text(ConfigSchema::CACHE_SHARED_PREFIX),
            $logger,
            $breaker,
        );
    }

    /** La cache a tre livelli: memoria, deposito condiviso, disco. */
    private static function cache(string $appRoot, SharedClient $shared, Logger $logger, CircuitBreaker $breaker): Chain
    {
        return new Chain([
            new MemoryStore(),
            new SharedStore($shared, FileCache::RETENTION_SECONDS, $logger),

            new FileStore(new FileCache($appRoot . '/var/cache', $logger, $breaker)),
        ]);
    }
}
