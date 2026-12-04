<?php

declare(strict_types=1);

namespace Modules\Admin\Plugins\Http;

use Modules\Admin\Plugins\Workspace\LayoutManager;
use Neo\Network\Http\Contracts\ExceptionHandlerContract;
use Neo\Network\Http\Request;

/** Сохранение и сброс личной раскладки плагина (вызывается JS admin-workspace.js). */
final class LayoutController
{
    public function save(Request $request, string $plugin): mixed
    {
        [, $p] = Pages::open($request, $plugin);

        $input = $request->json();

        if (!is_array($input)) {
            return response()->json(['message' => 'Bad layout'], 422);
        }

        $layout = LayoutManager::sanitize($p, $input);

        try {
            LayoutManager::store($p)->put($p, $request, $layout);
        } catch (\LengthException $e) {
            return response()->json(['message' => $e->getMessage()], 413);
        } catch (\Throwable $e) {
            kernel(ExceptionHandlerContract::class)->report($e);

            return response()->json(['message' => 'Не удалось сохранить раскладку.'], 500);
        }

        return response()->json(['ok' => true, 'layout' => $layout]);
    }

    public function reset(Request $request, string $plugin): mixed
    {
        [, $p] = Pages::open($request, $plugin);

        LayoutManager::store($p)->forget($p, $request);

        return response()->json(['ok' => true]);
    }
}
