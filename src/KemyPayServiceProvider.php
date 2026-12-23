<?php

declare(strict_types=1);

namespace KemyPay\Laravel;

use Illuminate\Contracts\Container\Container;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use KemyPay\Exception\InvalidArgumentException;
use KemyPay\KemyPayClient;
use KemyPay\Laravel\Console\WebhookTestCommand;
use KemyPay\Laravel\Http\Middleware\VerifyWebhookSignature;
use KemyPay\Laravel\View\KemyPayJs;
use KemyPay\Laravel\Webhooks\WebhookVerifier;
use Psr\Http\Client\ClientInterface;

/**
 * Registers KemyPay in Laravel (auto-discovered): config, client, facade, webhook route and middleware, Blade
 * directive and artisan command.
 */
final class KemyPayServiceProvider extends ServiceProvider
{
    /**
     * Bind your own PSR-18 client to this name to replace the built-in curl client (Guzzle with a proxy, a fake
     * client in your tests…).
     */
    public const HTTP_CLIENT = 'kemypay.http_client';

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/kemypay.php', 'kemypay');

        $this->app->singleton(KemyPayClient::class, static function (Container $app): KemyPayClient {
            $config = (array) $app->make('config')->get('kemypay', []);
            $key = $config['secret_key'] ?? null;
            if (!is_string($key) || trim($key) === '') {
                throw new InvalidArgumentException('KemyPay: set KEMYPAY_SECRET_KEY (sk_test_… or sk_live_…) in your .env. Find it in Developers → API keys of your KemyPay space.');
            }

            $options = [
                'api_base' => is_string($config['api_base'] ?? null) && $config['api_base'] !== '' ? $config['api_base'] : KemyPayClient::DEFAULT_API_BASE,
                'max_retries' => (int) ($config['max_retries'] ?? KemyPayClient::DEFAULT_MAX_RETRIES),
                'max_retry_delay' => (float) ($config['max_retry_delay'] ?? KemyPayClient::DEFAULT_MAX_RETRY_DELAY),
            ];
            if ($app->bound(self::HTTP_CLIENT)) {
                $client = $app->make(self::HTTP_CLIENT);
                if (!$client instanceof ClientInterface) {
                    throw new InvalidArgumentException(sprintf('KemyPay: "%s" must be a PSR-18 client (Psr\Http\Client\ClientInterface).', self::HTTP_CLIENT));
                }
                $options['http_client'] = $client;
            } else {
                $options['timeout'] = (float) ($config['timeout'] ?? 30);
                $options['connect_timeout'] = (float) ($config['connect_timeout'] ?? 10);
            }

            return new KemyPayClient($key, $options);
        });

        $this->app->singleton(KemyPayManager::class, static fn (Container $app): KemyPayManager => new KemyPayManager($app));
        $this->app->alias(KemyPayManager::class, 'kemypay');

        $this->app->bind(WebhookVerifier::class, static fn (Container $app): WebhookVerifier => WebhookVerifier::fromConfig(
            (array) $app->make('config')->get('kemypay.webhook', []),
        ));

        $this->app->bind(KemyPayJs::class, static fn (Container $app): KemyPayJs => new KemyPayJs(
            $app->make(KemyPayManager::class),
            $app->make('config'),
        ));
    }

    public function boot(): void
    {
        $this->app->make(Router::class)->aliasMiddleware('kemypay.webhook', VerifyWebhookSignature::class);

        if ((bool) $this->app->make('config')->get('kemypay.webhook.enabled', true) && !$this->app->routesAreCached()) {
            $this->loadRoutesFrom(__DIR__ . '/../routes/webhook.php');
        }

        Blade::directive('kemypayJs', static fn (string $expression): string => '<?php echo app(\\' . KemyPayJs::class . '::class)->render(' . (trim($expression) !== '' ? $expression : '[]') . '); ?>');

        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__ . '/../config/kemypay.php' => $this->app->configPath('kemypay.php')], 'kemypay-config');
            $this->commands([WebhookTestCommand::class]);
        }
    }
}
