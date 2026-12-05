<?php

declare(strict_types=1);

namespace Modules\Admin\Plugins\Analytics;

use Modules\Admin\Plugins\Http\Pages;
use Neo\Network\Http\Request;

final class AnalyticsController
{
    public function index(Request $request): mixed
    {
        [$admin, $plugin] = Pages::open($request, 'analytics');

        $collect = $plugin->collectUrl();
        $config = [
            'events' => $admin->url('monitoring/analytics/events'),
            'collect' => $collect,
            'site' => (string) ($plugin->settings('sites', [])[0] ?? $plugin->settings('site', 'my-site')),
            'trackerSrc' => $admin->asset('JS/wex-monitoring-tracker.min.js'),
            'siteUrl' => rtrim((string) $plugin->settings('site_url', ''), '/'),
            'goals' => array_values((array) $plugin->settings('goals', ['purchase'])),
            'days' => max(1, (int) $plugin->settings('days', 7)),
            'refresh' => max(0, (int) $plugin->settings('refresh', 30)),
        ];

        $profiler = ProfilerAccess::allows($admin->user());

        if ($profiler) {
            $base = 'monitoring/analytics/profiler';
            $config['profiler'] = [
                'routes' => $admin->url($base . '/routes'),
                'runs' => $admin->url($base . '/runs'),
                'run' => $admin->url($base . '/run'),
                'arm' => $admin->url($base . '/arm'),
                'disarm' => $admin->url($base . '/disarm'),
                'forget' => $admin->url($base . '/forget'),
                'admin' => '/' . trim((string) config('admin.url', 'admin'), '/'),
            ];
        }

        $actions = (string) view('admin::Plugins.Analytics.Actions', [
            'range' => $config['days'],
            'ranges' => [1 => '24h', 7 => '7d', 30 => '30d', 0 => 'all'],
        ]);

        return Pages::render($request, $admin, $plugin, 'admin::Plugins.Analytics.Page', [
            'actions' => $actions,
            'profiler' => $profiler,
            'config' => json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP),
        ]);
    }

    /** События для вьюера (NDJSON): ?days=N (0 — всё хранимое). */
    public function events(Request $request): mixed
    {
        [, $plugin] = Pages::open($request, 'analytics');

        $days = max(0, (int) $request->query('days', (int) $plugin->settings('days', 7)));
        $from = $days === 0 ? 0 : (int) ((time() - $days * 86400) * 1000);

        $lines = array_map(
            static fn (array $e): string => (string) json_encode($e, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE),
            EventStore::fromConfig()->read($from),
        );

        return response()->make(implode("\n", $lines), 200, [
            'Content-Type' => 'application/x-ndjson; charset=utf-8',
            'Cache-Control' => 'no-store',
        ]);
    }
}
