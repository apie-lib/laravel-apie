<?php
namespace Apie\LaravelApie;

use Apie\AiInstructor\AiInstructorServiceProvider;
use Apie\ApieCommonPlugin\ApieCommonPluginServiceProvider;
use Apie\ApieFileSystem\ApieFileSystemServiceProvider;
use Apie\CmsApiDropdownOption\CmsDropdownServiceProvider;
use Apie\Common\AddBasicAuthServiceProvider;
use Apie\Common\CommonServiceProvider;
use Apie\Common\ContextBuilders\FrameworkContextBuilder;
use Apie\Common\Events\AddAuthenticationCookie;
use Apie\Common\Interfaces\BoundedContextSelection;
use Apie\Common\Interfaces\DashboardContentFactoryInterface;
use Apie\Common\Wrappers\BoundedContextHashmapFactory;
use Apie\Common\Wrappers\ConsoleCommandFactory as CommonConsoleCommandFactory;
use Apie\Console\ConsoleServiceProvider;
use Apie\Core\CoreServiceProvider;
use Apie\Core\Session\CsrfTokenProvider;
use Apie\Core\Session\SessionFactoryInterface;
use Apie\DoctrineEntityConverter\DoctrineEntityConverterProvider;
use Apie\DoctrineEntityDatalayer\Commands\ApieUpdateIdfCommand;
use Apie\DoctrineEntityDatalayer\DoctrineEntityDatalayerServiceProvider;
use Apie\DoctrineEntityDatalayer\EntityReindexer;
use Apie\DoctrineEntityDatalayer\IndexStrategy\BackgroundIndexStrategy;
use Apie\DoctrineEntityDatalayer\IndexStrategy\DirectIndexStrategy;
use Apie\DoctrineEntityDatalayer\IndexStrategy\IndexAfterResponseIsSentStrategy;
use Apie\DoctrineEntityDatalayer\IndexStrategy\IndexStrategyInterface;
use Apie\Export\ExportServiceProvider;
use Apie\Faker\FakerServiceProvider;
use Apie\FtpServer\FtpServerServiceProvider;
use Apie\Graphql\GraphqlServiceProvider;
use Apie\HtmlBuilders\ErrorHandler\CmsErrorRenderer;
use Apie\HtmlBuilders\HtmlBuilderServiceProvider;
use Apie\JavascriptCdn\JavascriptCdnServiceProvider;
use Apie\LaravelApie\Config\ValidateAndSanitizeConfig;
use Apie\LaravelApie\ContextBuilders\ApieCurrentUserContextBuilder;
use Apie\LaravelApie\ContextBuilders\CsrfTokenContextBuilder;
use Apie\LaravelApie\ContextBuilders\LaravelLocaleContextBuilder;
use Apie\LaravelApie\ContextBuilders\LogoutUrlContextBuilder;
use Apie\LaravelApie\ContextBuilders\RegisterBoundedContextActionContextBuilder;
use Apie\Common\Session\FormStateStorage;
use Apie\LaravelApie\ContextBuilders\SessionContextBuilder;
use Apie\LaravelApie\ErrorHandler\ApieErrorRenderer;
use Apie\LaravelApie\ErrorHandler\Handler;
use Apie\LaravelApie\Providers\CmsServiceProvider;
use Apie\LaravelApie\Providers\SecurityServiceProvider;
use Apie\LaravelApie\Session\LaravelSessionFactory;
use Apie\LaravelApie\Wrappers\Cms\DashboardContentFactory;
use Apie\LaravelApie\Wrappers\Core\BoundedContextSelected;
use Apie\LaravelApie\Wrappers\Queue\BackgroundProcessPersistListener;
use Apie\Maker\MakerServiceProvider;
use Apie\McpServer\McpServerServiceProvider;
use Apie\RestApi\RestApiServiceProvider;
use Apie\SchemaGenerator\SchemaGeneratorServiceProvider;
use Apie\Serializer\SerializerServiceProvider;
use Apie\ServiceProviderGenerator\TagMap;
use Apie\TypescriptClientBuilder\TypescriptClientBuilderServiceProvider;
use Apie\Webdav\WebdavServiceProvider;
use Illuminate\Config\Repository;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Support\ServiceProvider;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\Console\Application;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Lock\LockFactory;

class ApieServiceProvider extends ServiceProvider
{
    /**
     * @var array<string, class-string<ServiceProvider>> $alreadyRegistered
     */
    private array $alreadyRegistered = [];
    /**
     * @var array<string, array<int, class-string<ServiceProvider>>> $dependencies
     */
    private array $dependencies = [
        'enable_ai_instructor' => [
            AiInstructorServiceProvider::class,
        ],
        'enable_basic_auth' => [
            AddBasicAuthServiceProvider::class,
        ],
        'enable_common_plugin' => [
            ApieCommonPluginServiceProvider::class,
        ],
        'enable_cms' => [
            CommonServiceProvider::class,
            HtmlBuilderServiceProvider::class, // it's important that this loads before CmsServiceProvider!!!
            JavascriptCdnServiceProvider::class,
            CmsServiceProvider::class,
            SerializerServiceProvider::class,
        ],
        'enable_cms_dropdown' => [
            CommonServiceProvider::class,
            CmsDropdownServiceProvider::class,
        ],
        'enable_core' => [
            CoreServiceProvider::class,
        ],
        'enable_console' => [
            CommonServiceProvider::class,
            ConsoleServiceProvider::class, // it's important that this loads after CommonServiceProvider!!!
            SerializerServiceProvider::class,
        ],
        'enable_doctrine_entity_converter' => [
            CoreServiceProvider::class,
            DoctrineEntityConverterProvider::class,
        ],
        'enable_doctrine_entity_datalayer' => [
            CoreServiceProvider::class,
            DoctrineEntityConverterProvider::class,
            DoctrineEntityDatalayerServiceProvider::class,
        ],
        'enable_export' => [
            SerializerServiceProvider::class,
            ExportServiceProvider::class,
        ],
        'enable_security' => [
            CommonServiceProvider::class,
            SerializerServiceProvider::class,
            SecurityServiceProvider::class,
        ],
        'enable_rest_api' => [
            CommonServiceProvider::class,
            RestApiServiceProvider::class,
            SchemaGeneratorServiceProvider::class,
            SerializerServiceProvider::class,
        ],
        'enable_faker' => [
            FakerServiceProvider::class,
        ],
        'enable_ftp' => [
            ApieFileSystemServiceProvider::class,
            FtpServerServiceProvider::class,
        ],
        'enable_graphql' => [
            CommonServiceProvider::class,
            SerializerServiceProvider::class,
            GraphqlServiceProvider::class,
        ],
        'enable_maker' => [
            MakerServiceProvider::class,
        ],
        'enable_mcp_server' => [
            CommonServiceProvider::class,
            SerializerServiceProvider::class,
            McpServerServiceProvider::class,
        ],
        'enable_typescript_client_builder' => [
            TypescriptClientBuilderServiceProvider::class,
        ],
        'enable_webdav' => [
            ApieFileSystemServiceProvider::class,
            WebdavServiceProvider::class,
        ]
    ];

    private function autoTagHashmapActions(): void
    {
        $boundedContextConfig = config('apie.bounded_contexts');
        $scanBoundedContextConfig = config('apie.scan_bounded_contexts');
        $factory = new BoundedContextHashmapFactory(
            $boundedContextConfig ?? [],
            $scanBoundedContextConfig ?? [],
            new EventDispatcher(),
        );
        $hashmap = $factory->create();
        foreach ($hashmap as $boundedContext) {
            foreach ($boundedContext->actions as $action) {
                $class = $action->getDeclaringClass();
                if (!$class->isInstantiable()) {
                    continue;
                }
                $className = $class->name;
                TagMap::register(
                    $this->app,
                    $className,
                    ['apie.context']
                );
            }
        }
    }

    public function boot(): void
    {
        $this->autoTagHashmapActions();
        $this->loadViewsFrom(__DIR__ . '/../templates', 'apie');
        $this->loadRoutesFrom(__DIR__.'/../resources/routes.php');

        if ($this->app->runningInConsole()) {
            $commands = [];
            if ($this->app->bound(ApieUpdateIdfCommand::class)) {
                $commands[] = ApieUpdateIdfCommand::class;
            }
            // for some reason these are not called in integration tests without re-registering them
            foreach (TagMap::getServiceIdsWithTag($this->app, 'console.command') as $taggedCommand) {
                $serviceId = 'apie.console.tagged.' . $taggedCommand;
                $this->app->singleton($serviceId, function () use ($taggedCommand) {
                    return $this->app->get($taggedCommand);
                });
                $commands[] = $serviceId;
            }
            if ($this->app->bound('apie.console.factory')) {
                /** @var CommonConsoleCommandFactory $factory */
                $factory = $this->app->get('apie.console.factory');
                foreach ($factory->create($this->app->get(Application::class)) as $command) {
                    $serviceId = 'apie.console.registered.' . $command->getName();
                    $this->app->instance($serviceId, $command);
                    $commands[] = $serviceId;
                }
            }
            $this->commands($commands);
        }

        $this->app->booted(function () {
            TagMap::markBooted($this->app);
            TagMap::registerEvents($this->app);
        });
    }

    public function register()
    {
        EncryptCookies::except(AddAuthenticationCookie::COOKIE_NAME);
        $this->mergeConfigFrom(__DIR__ . '/../resources/apie.php', 'apie');

        $this->app->bind(SessionFactoryInterface::class, LaravelSessionFactory::class);

        $this->app->bind(FrameworkContextBuilder::class, function () {
            return new FrameworkContextBuilder('laravel');
        });
        TagMap::register($this->app, FrameworkContextBuilder::class, ['apie.core.context_builder']);

        $this->app->bind(\Symfony\Contracts\Cache\CacheInterface::class, function () {
            return new Wrappers\Cache\LaravelCache($this->app->make('cache.store'));
        });

        // add PSR-14 support if needed:
        if (!$this->app->bound(EventDispatcherInterface::class)) {
            $this->app->bind(EventDispatcherInterface::class, function () {
                return new class($this->app->make(Dispatcher::class)) implements EventDispatcherInterface {
                    public function __construct(private readonly Dispatcher $dispatcher)
                    {
                    }

                    public function dispatch(object $event): object
                    {
                        $this->dispatcher->dispatch($event);
                        return $event;
                    }
                };
            });
        }

        // fix for https://github.com/laravel/framework/issues/30415
        $this->app->extend(
            ServerRequestInterface::class,
            function (ServerRequestInterface $psrRequest) {
                $route = $this->app->make('request')->route();
                if ($route) {
                    $parameters = $route->parameters();
                    foreach ($parameters as $key => $value) {
                        $psrRequest = $psrRequest->withAttribute($key, $value);
                    }
                }
                return $psrRequest;
            }
        );

        $this->app->bind(IndexStrategyInterface::class, function () {
            $config = config();
            if ($config->get('apie.enable_doctrine_entity_datalayer')) {
                $type = $config->get('apie.doctrine.indexing.type', 'direct');
                return match ($type) {
                    'direct' => new DirectIndexStrategy($this->app->get(EntityReindexer::class)),
                    'late' => new IndexAfterResponseIsSentStrategy($this->app->get(EntityReindexer::class)),
                    'background' => new BackgroundIndexStrategy(),
                    default => $this->app->get(config('apie.doctrine.indexing.service', DirectIndexStrategy::class)),
                };
            }

            return new DirectIndexStrategy($this->app->get(EntityReindexer::class));
        });

        $this->app->bind(ApieErrorRenderer::class, function () {
            return new ApieErrorRenderer(
                $this->app->bound(CmsErrorRenderer::class) ? $this->app->make(CmsErrorRenderer::class) : null,
                $this->app->make(\Apie\Common\ErrorHandler\ApiErrorRenderer::class),
                config('apie.cms.base_url')
            );
        });

        $this->app->extend(ExceptionHandler::class, function (ExceptionHandler $service) {
            return new Handler($this->app, $service);
        });

        $this->app->bind(LockFactory::class, function () {
            $config = config('apie.lock_store');
            return new LockFactory($this->app->get($config));
        });
        
        $this->app->bind(DashboardContentFactoryInterface::class, DashboardContentFactory::class);
        $this->app->bind(BoundedContextSelection::class, BoundedContextSelected::class);

        $this->alreadyRegistered = [];
        $parsedConfig = ValidateAndSanitizeConfig::process(config('apie'));
        foreach ($this->dependencies as $configKey => $dependencies) {
            if ($parsedConfig[$configKey] ?? false) {
                foreach ($dependencies as $dependency) {
                    if (!isset($this->alreadyRegistered[$dependency])) {
                        $this->alreadyRegistered[$dependency] = $dependency;
                        $this->app->register($dependency);
                    }
                }
            }
        }

        TagMap::register($this->app, LaravelLocaleContextBuilder::class, ['apie.core.context_builder']);
        $this->app->tag(LaravelLocaleContextBuilder::class, ['apie.core.context_builder']);

        //$this->app->bind(CsrfTokenProvider::class, CsrfTokenContextBuilder::class);
        TagMap::register($this->app, CsrfTokenContextBuilder::class, ['apie.core.context_builder']);
        $this->app->tag(CsrfTokenContextBuilder::class, ['apie.core.context_builder']);

        // this has to be added after CsrfTokenContextBuilder!
        $this->app->singleton(
            FormStateStorage::class,
            fn () => new FormStateStorage((int) config('apie.cms.max_stored_form_states', FormStateStorage::DEFAULT_MAX_ENTRIES))
        );
        $this->app->bind(SessionContextBuilder::class);
        TagMap::register($this->app, SessionContextBuilder::class, ['apie.core.context_builder']);
        $this->app->tag(SessionContextBuilder::class, ['apie.core.context_builder']);

        $this->app->bind(ApieCurrentUserContextBuilder::class);
        TagMap::register($this->app, ApieCurrentUserContextBuilder::class, ['apie.core.context_builder', 'kernel.event_subscriber']);
        $this->app->tag(ApieCurrentUserContextBuilder::class, ['apie.core.context_builder', 'kernel.event_subscriber']);

        $this->app->bind(LogoutUrlContextBuilder::class, function () {
            return new LogoutUrlContextBuilder(config('apie.logout_url'));
        });
        TagMap::register($this->app, LogoutUrlContextBuilder::class, ['apie.core.context_builder']);
        $this->app->tag(LogoutUrlContextBuilder::class, ['apie.core.context_builder']);

        TagMap::register($this->app, RegisterBoundedContextActionContextBuilder::class, ['apie.core.context_builder']);
        $this->app->tag(RegisterBoundedContextActionContextBuilder::class, ['apie.core.context_builder']);
        $this->app->resolving('config', function (Repository $config) {
            $this->sanitizeConfig($config);
            $newParsedConfig = $config->get('apie');
            foreach ($this->dependencies as $configKey => $dependencies) {
                if ($newParsedConfig[$configKey] ?? false) {
                    foreach ($dependencies as $dependency) {
                        if (!isset($this->alreadyRegistered[$dependency])) {
                            $this->alreadyRegistered[$dependency] = $dependency;
                            $this->app->register($dependency);
                        }
                    }
                }
            }
            return $config;
        });

        TagMap::register($this->app, BackgroundProcessPersistListener::class, ['kernel.event_subscriber']);
    }

    private function sanitizeConfig(Repository $config): void
    {
        $rawConfig = $config->get('apie');
        $processedConfig = ValidateAndSanitizeConfig::process($rawConfig);

        $config->set('apie', $processedConfig);
    }
}
