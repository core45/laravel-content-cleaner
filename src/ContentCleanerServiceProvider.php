<?php

declare(strict_types=1);

namespace Core45\ContentCleaner;

use Core45\ContentCleaner\Contracts\ContentCleanerContract;
use Core45\ContentCleaner\Services\ContentInspector;
use Core45\ContentCleaner\Services\ContentMarkCleaner;
use Core45\ContentCleaner\Services\MediaMarkCleaner;
use Core45\ContentCleaner\Services\WatermarksClient;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;
use Psr\Log\LoggerInterface;

final class ContentCleanerServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/content-cleaner.php', 'content-cleaner');

        $this->app->singleton(WatermarksClient::class, function ($app): WatermarksClient {
            /** @var ConfigRepository $config */
            $config = $app->make('config');

            return new WatermarksClient(
                http: $app->make(HttpFactory::class),
                baseUrl: rtrim((string) $config->get('content-cleaner.url'), '/'),
                apiKey: $this->nullableString($config->get('content-cleaner.api_key')),
                timeout: (int) $config->get('content-cleaner.timeout', 3),
                connectTimeout: (int) $config->get('content-cleaner.connect_timeout', 1),
            );
        });

        $this->app->singleton(ContentMarkCleaner::class, function ($app): ContentMarkCleaner {
            /** @var ConfigRepository $config */
            $config = $app->make('config');

            /** @var array<string, bool> $options */
            $options = (array) $config->get('content-cleaner.options', []);

            return new ContentMarkCleaner(
                client: $app->make(WatermarksClient::class),
                logger: $this->logger($config),
                enabled: (bool) $config->get('content-cleaner.enabled', false),
                failOpen: (bool) $config->get('content-cleaner.fail_open', true),
                preserveNonBreakingSpaces: (bool) $config->get('content-cleaner.preserve_nbsp', true),
                options: $options,
            );
        });

        $this->app->singleton(MediaMarkCleaner::class, function ($app): MediaMarkCleaner {
            /** @var ConfigRepository $config */
            $config = $app->make('config');

            return new MediaMarkCleaner(
                client: $app->make(WatermarksClient::class),
                logger: $this->logger($config),
                enabled: (bool) $config->get('content-cleaner.enabled', false)
                    && (bool) $config->get('content-cleaner.media.enabled', true),
                failOpen: (bool) $config->get('content-cleaner.fail_open', true),
                maxBytes: (int) $config->get('content-cleaner.media.max_bytes', 33_554_432),
            );
        });

        $this->app->singleton(ContentInspector::class, function ($app): ContentInspector {
            /** @var ConfigRepository $config */
            $config = $app->make('config');

            /** @var list<string> $locales */
            $locales = array_values(array_filter(
                (array) $config->get('content-cleaner.stylometry.locales', ['en']),
                'is_string'
            ));

            return new ContentInspector(
                client: $app->make(WatermarksClient::class),
                logger: $this->logger($config),
                enabled: (bool) $config->get('content-cleaner.stylometry.enabled', true),
                enabledLocales: $locales,
                scoreScale: (int) $config->get('content-cleaner.stylometry.score_scale', 100),
                minimumWords: (int) $config->get('content-cleaner.stylometry.min_words', 30),
            );
        });

        $this->app->bind(ContentCleanerContract::class, ContentMarkCleaner::class);
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/content-cleaner.php' => config_path('content-cleaner.php'),
        ], 'content-cleaner-config');

        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'content-cleaner');
    }

    private function logger(ConfigRepository $config): LoggerInterface
    {
        $channel = $this->nullableString($config->get('content-cleaner.log_channel'));

        return $channel === null ? Log::getFacadeRoot() : Log::channel($channel);
    }

    private function nullableString(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
