<?php

declare(strict_types=1);

namespace Modules\Admin\Plugins\Queues;

use Modules\Admin\Plugins\Http\Pages;
use Neo\Network\Http\Request;

final class QueuesController
{
    public function overview(Request $request): mixed
    {
        return $this->page($request, 'overview');
    }

    public function jobsPage(Request $request): mixed
    {
        return $this->page($request, 'jobs');
    }

    public function failedPage(Request $request): mixed
    {
        return $this->page($request, 'failed');
    }

    public function workersPage(Request $request): mixed
    {
        return $this->page($request, 'workers');
    }

    public function apiOverview(Request $request): mixed
    {
        Pages::open($request, 'queues');

        return response()->json(QueueInspector::make()->overview());
    }

    public function apiJobs(Request $request): mixed
    {
        [, $plugin] = Pages::open($request, 'queues');
        $before = (string) $request->query('before', '');

        return response()->json(QueueInspector::make()->jobs([
            'status' => (string) $request->query('status', ''),
            'queue' => substr((string) $request->query('queue', ''), 0, 120),
            'q' => substr((string) $request->query('q', ''), 0, 120),
        ], $before === '' ? null : (int) $before, max(10, min(200, (int) $request->query('limit', (int) $plugin->settings('page_size', 50))))));
    }

    public function apiPending(Request $request): mixed
    {
        Pages::open($request, 'queues');

        return response()->json(QueueInspector::make()->pending(50));
    }

    public function apiFailed(Request $request): mixed
    {
        [, $plugin] = Pages::open($request, 'queues');

        return response()->json(QueueInspector::make()->failed(
            max(1, (int) $request->query('page', 1)),
            max(10, min(100, (int) $request->query('limit', (int) $plugin->settings('page_size', 50)))),
        ));
    }

    public function apiWorkers(Request $request): mixed
    {
        Pages::open($request, 'queues');

        return response()->json(QueueInspector::make()->workers());
    }

    /** Повторить одну (id) или все (all: true) провалившиеся задачи. */
    public function retry(Request $request): mixed
    {
        $this->manage($request);
        $input = (array) $request->json();
        $inspector = QueueInspector::make();

        if (!empty($input['all'])) {
            return response()->json(['ok' => true, 'count' => $inspector->retryAll()]);
        }

        $ok = $inspector->retry((string) ($input['id'] ?? ''));

        return response()->json(['ok' => $ok, 'count' => $ok ? 1 : 0], $ok ? 200 : 404);
    }

    public function forget(Request $request): mixed
    {
        $this->manage($request);
        $ok = QueueInspector::make()->forget((string) (((array) $request->json())['id'] ?? ''));

        return response()->json(['ok' => $ok], $ok ? 200 : 404);
    }

    public function flush(Request $request): mixed
    {
        $this->manage($request);

        return response()->json(['ok' => true, 'count' => QueueInspector::make()->flush()]);
    }

    private function manage(Request $request): void
    {
        [$admin, $plugin] = Pages::open($request, 'queues');

        abort_unless($plugin->canManage($admin), 403);
    }

    private function page(Request $request, string $tab): mixed
    {
        [$admin, $plugin] = Pages::open($request, 'queues');

        $config = [
            'api' => $admin->url('monitoring/queues/api'),
            'poll' => max(2, (int) $plugin->settings('poll', 5)),
            'pageSize' => max(10, min(100, (int) $plugin->settings('page_size', 50))),
            'canManage' => $plugin->canManage($admin),
            'urls' => [
                'overview' => $plugin->url(), 'jobs' => $plugin->url('jobs'),
                'failed' => $plugin->url('failed'), 'workers' => $plugin->url('workers'),
            ],
            'daemon' => 'php cli serve:queue',
        ];

        return Pages::render($request, $admin, $plugin, 'admin::Plugins.Queues.Page', [
            'config' => json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP),
        ], $plugin->t('title'), $tab);
    }
}
