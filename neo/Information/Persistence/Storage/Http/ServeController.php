<?php

declare(strict_types=1);

namespace Neo\Information\Persistence\Storage\Http;

use Neo\Information\Persistence\Storage\Exceptions\StorageException;
use Neo\Information\Persistence\Storage\Storage;
use Neo\Network\Http\Request;

/**
 * Отдача файлов публичного диска без симлинка public/storage: GET /storage/{путь}.
 *
 * Нужна там, где ссылку не сделать (Windows без junction, хостинг без ln). Если веб-сервер или встроенный сервер
 * уже отдал файл статикой, до этого контроллера запрос не доходит. Скрытые файлы (.gitkeep, .env) не отдаются,
 * опасные для показа типы (HTML, SVG) FileResponse отдаёт скачиванием.
 */
final class ServeController
{
    public function show(Request $request, string $path): mixed
    {
        $path = trim(rawurldecode($path), '/');

        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment[0] === '.') {
                abort(404);
            }
        }

        try {
            $disk = Storage::disk((string) config('storage.route.disk', 'public'));

            $disk->exists($path) || abort(404);

            return response()->file($disk->path($path), ['Cache-Control' => 'public, max-age=3600']);
        } catch (StorageException) {
            abort(404);
        }
    }
}
