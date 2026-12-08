<?php

declare(strict_types=1);

namespace Neo\Network\Docs;

use Neo\Foundation\Kernel\ServiceContainer;
use Neo\Foundation\Kernel\ServiceProvider;
use Neo\Information\Markdown\MarkdownManager;
use Neo\Information\Markdown\Rendering\ViewRenderer;
use Neo\Information\Markdown\Transfer\MarkdownTransfer;
use Neo\Information\Persistence\Database\DatabaseManager;
use Neo\Information\Search\Managers\SearchManager;
use Neo\Information\Search\Transfers\SearchTransfer;
use Neo\Network\Http\Request;
use Neo\Network\Http\Routing\Router;

/**
 * Документация из markdown-файлов. Добавить в `app.providers` после HttpServiceProvider и SearchServiceProvider.
 *
 *   Route::docs('/docs');                    // папка из app/Config/Docs.php
 *   Route::docs('/guide', base_path('guide')); // другая папка под другим адресом
 *
 * `/docs/api` (Route::documentation из ResourceAPI) остаётся отдельным маршрутом: статический путь важнее `/docs/{path}`.
 */
class DocsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->loadConfig(__DIR__ . '/config.php', 'docs');
        $this->publish([__DIR__ . '/config.php' => base_path('app/Config/Docs.php')], 'docs');

        # Роутер читает файлы маршрутов в boot() HttpServiceProvider, раньше boot() этого провайдера:
        # макрос Route::docs() должен быть готов уже на этапе register().
        self::wire($this->make(Router::class), $this->container());
    }

    public function boot(): void
    {
        # Шаблоны модуля доступны как «docs::…»; свои пространства имён приложения не затираются.
        if (config('view.namespaces.docs') === null) {
            config(['view.namespaces.docs' => __DIR__ . '/Views']);
        }
    }

    public static function wire(Router $router, ServiceContainer $container): void
    {
        $router->macro('docs', function (string $uri = '/docs', ?string $path = null) use ($container): void {
            $config = (array) config('docs', []);

            if (!($config['enabled'] ?? true)) {
                return;
            }

            if ($path !== null) {
                $config['path'] = $path;
            }

            $base = '/' . trim($uri, '/');
            $base = $base === '/' ? '' : $base;
            $repository = DocsServiceProvider::repository($config, $base);

            $search = null;
            $controller = new DocsController($repository, static function () use (&$search, $container, $repository, $config): ?DocsSearch {
                if (!($config['search']['enabled'] ?? true)) {
                    return null;
                }

                return $search ??= new DocsSearch(
                    $container->make(SearchManager::class),
                    $container->make(DatabaseManager::class),
                    $repository,
                    $container->make(SearchTransfer::class)->connection,
                );
            });

            $this->get($base === '' ? '/' : $base, fn (Request $request) => $controller->index($request))->name('docs.index');
            $this->get($base . '/_search', fn (Request $request) => $controller->search($request))->name('docs.search');
            $this->get($base . '/_asset/{path}', fn (Request $request, string $path) => $controller->asset($request, $path))
                ->where('path', '.+')->name('docs.asset');
            $this->get($base . '/{path}', fn (Request $request, string $path) => $controller->page($request, $path))
                ->where('path', '.+')->name('docs.page');
        });
    }

    /**
     * @param array<string, mixed> $config
     */
    public static function repository(array $config, string $base): DocsRepository
    {
        $cache = rtrim((string) ($config['cache']['path'] ?? sys_get_temp_dir()), '/\\');

        # Отдельный менеджер (global = false): свои режимы HTML и кэш, фасад Markdown не затрагивается.
        $markdown = new MarkdownManager(
            new MarkdownTransfer([
                'format' => 'array',
                'modes' => ['html' => [
                    'escape' => (bool) ($config['html']['escape'] ?? false),
                    'sanitize' => (bool) ($config['html']['sanitize'] ?? false),
                ]],
                'cache' => ['enabled' => true, 'path' => $cache . '/markdown'],
            ]),
            null,
            new ViewRenderer(),
            false,
        );

        return new DocsRepository($markdown, $config, $base);
    }
}
