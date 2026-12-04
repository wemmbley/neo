<?php

declare(strict_types=1);

namespace Modules\Admin\Plugins\Performance;

use Modules\Admin\Plugins\Http\Pages;
use Neo\Network\Http\Request;

final class PerformanceController
{
    public function index(Request $request): mixed
    {
        [$admin, $plugin] = Pages::open($request, 'performance');
        $client = MonitorClient::fromConfig();
        $error = null;

        try {
            $client->snapshot();
        } catch (MonitorUnavailable $e) {
            $error = $e;
        }

        $config = [
            'data' => $admin->url('monitoring/performance/data'),
            'poll' => max(1, (int) $plugin->settings('poll', 2)),
            'window' => max(1, (int) $plugin->settings('window', 5)),
            'tolerance' => max(1, (int) $plugin->settings('tolerance', 3)),
        ];

        $notice = (string) view('admin::Plugins.Performance.Notice', [
            'error' => $error?->getMessage(),
            'message' => $error === null ? '' : $this->message($plugin, $error->getMessage(), $client),
            'detail' => $error?->detail ?? '',
            'hint' => $plugin->t('error.hint'),
            'command' => 'php cli serve:monitor',
        ]);

        $actions = (string) view('admin::Plugins.Performance.Actions', [
            'windows' => [1, 5, 15, 30, 60],
            'current' => $config['window'],
            'label' => $plugin->t('window'),
        ]);

        return Pages::render($request, $admin, $plugin, 'admin::Plugins.Performance.Page', [
            'notice' => $notice,
            'actions' => $actions,
            'hideMain' => $error !== null,
            'config' => json_encode($config, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP),
        ]);
    }

    /** Снимок + (по запросу) ряд для графиков. Всегда 200: «демона нет» — штатное состояние страницы, а не сбой запроса. */
    public function data(Request $request): mixed
    {
        [, $plugin] = Pages::open($request, 'performance');
        $client = MonitorClient::fromConfig();

        try {
            $out = ['ok' => true, 'snapshot' => $client->snapshot()];

            if ((string) $request->query('series', '') === '1') {
                $out['series'] = $client->history((int) $request->query('minutes', (int) $plugin->settings('window', 5)));
            }

            return response()->json($out);
        } catch (MonitorUnavailable $e) {
            return response()->json(['ok' => false, 'reason' => $this->reason($e->getMessage()), 'message' => $this->message($plugin, $e->getMessage(), $client), 'detail' => $e->detail]);
        }
    }

    private function reason(string $raw): string
    {
        return in_array($raw, ['connect', 'timeout', 'auth'], true) ? $raw : 'error';
    }

    private function message(\Modules\Admin\Plugins\Plugin $plugin, string $raw, MonitorClient $client): string
    {
        return match ($this->reason($raw)) {
            'connect' => $plugin->t('error.connect', ['address' => $client->address()]),
            'timeout' => $plugin->t('error.timeout', ['address' => $client->address(), 'seconds' => rtrim(rtrim(number_format($client->timeout(), 1, '.', ''), '0'), '.')]),
            'auth' => $plugin->t('error.auth'),
            default => $plugin->t('error.other'),
        };
    }
}
