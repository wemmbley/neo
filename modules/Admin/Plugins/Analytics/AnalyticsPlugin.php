<?php

declare(strict_types=1);

namespace Modules\Admin\Plugins\Analytics;

use Modules\Admin\Plugins\Plugin;
use Modules\Admin\Plugins\Workspace\Workspace;
use Neo\Network\Http\Contracts\RequestContextContract;
use Neo\Network\Http\Facades\Route;
use Modules\Admin\Admin;
use Neo\Network\Http\Request;
use Neo\Security\RateLimiter\Limit;
use Neo\Security\RateLimiter\RateLimiter;

/**
 * Мониторинг → Аналитика: маркетинговая аналитика на трекере и вьюере Wex (wex-monitoring), из коробки со своим сервером.
 *
 * Сервер, которого Wex не поставляет, встроен сюда: публичный приём событий (CollectController, файлы NDJSON
 * в app/Storage/Analytics) и выдача их странице админки (AnalyticsController). Подключение к сайту:
 *
 *     <script src="/Resources/JS/wex-monitoring-tracker.min.js" data-endpoint="/analytics/collect" data-site="my-site" defer></script>
 *
 * (готовый код с вашими адресами показан на вкладке «Подключение»).
 *
 * Настройки (config admin.plugins.analytics): storage, permission, collect_path, sites, origins, anonymize_ip,
 * retention_days, max_events, max_body, rate_limit (событий-запросов с IP в минуту, 0 — без лимита), days, refresh,
 * goals, site_url (адрес сайта для карты кликов, если он не на домене админки), path (папка файлов).
 */
final class AnalyticsPlugin extends Plugin
{
    public function id(): string
    {
        return 'analytics';
    }

    public function label(): string
    {
        return $this->t('label');
    }

    public function icon(): string
    {
        return 'fa-solid fa-chart-pie';
    }

    public function order(): int
    {
        return 10;
    }

    public function defaults(): array
    {
        return [
            'storage' => 'database',
            'collect_path' => 'analytics/collect',
            'sites' => [],
            'origins' => ['*'],
            'anonymize_ip' => true,
            'retention_days' => 30,
            'max_events' => 100000,
            'max_body' => 262144,
            'rate_limit' => 300,
            'days' => 7,
            'refresh' => 30,
            'goals' => ['purchase'],
            'site_url' => '',
        ];
    }

    public function collectUrl(): string
    {
        return '/' . trim((string) $this->settings('collect_path', 'analytics/collect'), '/');
    }

    public function boot(): void
    {
        $limit = (int) $this->settings('rate_limit', 300);
        $limiter = kernel(RateLimiter::class);

        if ($limit > 0 && $limiter->limiter('analytics-collect') === null) {
            $limiter->for('analytics-collect', static fn (Request $request): Limit => Limit::perMinute($limit)->by($request->ip()));
        }
    }

    public function routes(): void
    {
        Route::get('/monitoring/analytics', [AnalyticsController::class, 'index'])->name('monitoring.analytics');
        Route::get('/monitoring/analytics/events', [AnalyticsController::class, 'events'])->name('monitoring.analytics.events');

        # Профилировщик роутов (xhprof): только root и admin, и только при APP_PROFILER=true (проверяет контроллер).
        Route::get('/monitoring/analytics/profiler/routes', [ProfilerController::class, 'routes'])->name('monitoring.analytics.profiler.routes');
        Route::get('/monitoring/analytics/profiler/runs', [ProfilerController::class, 'runs'])->name('monitoring.analytics.profiler.runs');
        Route::get('/monitoring/analytics/profiler/run', [ProfilerController::class, 'run'])->name('monitoring.analytics.profiler.run');
        Route::post('/monitoring/analytics/profiler/arm', [ProfilerController::class, 'arm'])->name('monitoring.analytics.profiler.arm');
        Route::post('/monitoring/analytics/profiler/disarm', [ProfilerController::class, 'disarm'])->name('monitoring.analytics.profiler.disarm');
        Route::post('/monitoring/analytics/profiler/forget', [ProfilerController::class, 'forget'])->name('monitoring.analytics.profiler.forget');
    }

    /** Приём событий: без сессии и CSRF (это запросы посетителей сайта, а не администраторов). */
    public function publicRoutes(): void
    {
        $post = Route::post($this->collectUrl(), [CollectController::class, 'collect']);
        (int) $this->settings('rate_limit', 300) > 0 && $post->middleware(['throttle:analytics-collect']);

        Route::options($this->collectUrl(), [CollectController::class, 'preflight']);
    }

    /** Пункты меню: «Аналитика» и, если доступен профилировщик, отдельный «Профилировщик» (вкладка этой же страницы). */
    public function menu(Admin $admin, string $path): array
    {
        $items = parent::menu($admin, $path);

        if (ProfilerAccess::allows($admin->user())) {
            $url = $this->url() . '#profiler';
            $item = $this->link($this->t('tabs.profiler'), $url, 'fa-solid fa-stopwatch', $path);
            # Тот же адрес, что у «Аналитики»: активным пункт не подсвечиваем, вкладку выбирает #profiler.
            $item['active'] = false;
            $items[] = $item;
        }

        return $items;
    }

    /** Вкладка «Профилировщик»: профилировщик включён и пользователь root или admin. */
    private function profilerVisible(): bool
    {
        try {
            $request = $this->currentRequest() ?? kernel(RequestContextContract::class)->request();

            return $request instanceof Request && ProfilerAccess::allows($request->user(config('admin.guard')));
        } catch (\Throwable) {
            return false;
        }
    }

    public function workspace(): Workspace
    {
        $workspace = Workspace::make()
            ->tab('overview', $this->t('tabs.overview'), 'fa-solid fa-chart-line', [
                ['id' => 'kpi', 'title' => $this->t('widgets.kpi'), 'span' => 12],
                ['id' => 'daily', 'title' => $this->t('widgets.daily'), 'span' => 6],
                ['id' => 'sources', 'title' => $this->t('widgets.sources'), 'span' => 6],
                ['id' => 'pages', 'title' => $this->t('widgets.pages'), 'span' => 6],
                ['id' => 'devices', 'title' => $this->t('widgets.devices'), 'span' => 6],
                ['id' => 'cart', 'title' => $this->t('widgets.cart'), 'span' => 12],
            ])
            ->tab('heat', $this->t('tabs.heat'), 'fa-solid fa-fire', [
                ['id' => 'heat', 'title' => $this->t('widgets.heat'), 'span' => 12],
            ])
            ->tab('forms', $this->t('tabs.forms'), 'fa-solid fa-list-check', [
                ['id' => 'summary', 'title' => $this->t('widgets.form_summary'), 'span' => 12],
                ['id' => 'steps', 'title' => $this->t('widgets.form_steps'), 'span' => 12],
            ])
            ->tab('funnels', $this->t('tabs.funnels'), 'fa-solid fa-filter', [
                ['id' => 'funnels', 'title' => $this->t('widgets.funnels'), 'span' => 12],
            ])
            ->tab('issues', $this->t('tabs.issues'), 'fa-solid fa-triangle-exclamation', [
                ['id' => 'rage', 'title' => $this->t('widgets.rage'), 'span' => 6],
                ['id' => 'dead', 'title' => $this->t('widgets.dead'), 'span' => 6],
                ['id' => 'errors', 'title' => $this->t('widgets.errors'), 'span' => 12],
                ['id' => 'vitals', 'title' => $this->t('widgets.vitals'), 'span' => 12],
            ])
            ->tab('events', $this->t('tabs.events'), 'fa-solid fa-bolt', [
                ['id' => 'custom', 'title' => $this->t('widgets.custom'), 'span' => 12],
                ['id' => 'stream', 'title' => $this->t('widgets.stream'), 'span' => 12],
            ])
            ->tab('setup', $this->t('tabs.setup'), 'fa-solid fa-plug', [
                ['id' => 'snippet', 'title' => $this->t('widgets.snippet'), 'span' => 12],
            ]);

        if ($this->profilerVisible()) {
            $workspace->tab('profiler', $this->t('tabs.profiler'), 'fa-solid fa-stopwatch', [
                ['id' => 'route', 'title' => $this->t('widgets.profiler_route'), 'span' => 12],
                ['id' => 'graph', 'title' => $this->t('widgets.profiler_graph'), 'span' => 12],
                ['id' => 'history', 'title' => $this->t('widgets.profiler_history'), 'span' => 12],
            ]);
        }

        return $workspace;
    }
}
