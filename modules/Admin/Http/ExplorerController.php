<?php

declare(strict_types=1);

namespace Modules\Admin\Http;

use Modules\Admin\Admin;
use Modules\Admin\Explorer\Explorer;
use Modules\Admin\Explorer\ExplorerException;
use Modules\Admin\Explorer\Provider;
use Modules\Admin\Registry;
use Neo\Information\Persistence\Storage\Contracts\UploadedFileContract;
use Neo\Network\Http\Request;

/**
 * Страница проводника и его JSON-API. API общий для всех провайдеров:
 *   GET  /explorer/{ключ}/api/list?folder=&q=&sort=
 *   POST /explorer/{ключ}/api/{folder.create | folder.rename | folder.delete | upload | file.rename | file.move | file.replace | file.delete}
 * Права проверяет провайдер (Provider::can): без права действие отвечает 403.
 */
final class ExplorerController
{
    /** Действие => требуемое право. */
    private const ABILITY = [
        'folder.create' => 'createFolder',
        'folder.rename' => 'rename',
        'folder.delete' => 'delete',
        'upload' => 'upload',
        'file.rename' => 'rename',
        'file.move' => 'move',
        'file.replace' => 'edit',
        'file.delete' => 'delete',
    ];

    public function __construct(private readonly Registry $registry) {}

    public function page(Request $request, string $provider): mixed
    {
        [$admin, $instance, $user] = $this->open($request, $provider);

        $abilities = [];

        foreach (['view', 'upload', 'createFolder', 'rename', 'move', 'edit', 'delete'] as $ability) {
            $abilities[$ability] = $instance->can($ability, $user);
        }

        return (string) view('admin::Pages.Explorer', [
            'admin' => $admin,
            'menu' => $admin->menu(),
            'flash' => session('admin_flash'),
            'title' => $instance->title(),
            'key' => $provider,
            'api' => $admin->url('explorer/' . $provider . '/api'),
            'abilities' => $abilities,
            'strings' => (array) __('admin::explorer'),
        ]);
    }

    public function list(Request $request, string $provider): mixed
    {
        [, $instance] = $this->open($request, $provider);

        return $this->guard(static function () use ($instance, $request): array {
            $folder = (string) $request->input('folder', '');

            return $instance->listing(
                $folder === '' ? null : $folder,
                trim((string) $request->input('q', '')),
                (string) $request->input('sort', 'name'),
            ) + ['ok' => true];
        });
    }

    public function action(Request $request, string $provider, string $action): mixed
    {
        [, $instance, $user] = $this->open($request, $provider);

        $ability = self::ABILITY[$action] ?? null;

        if ($ability === null) {
            return $this->json(['ok' => false, 'error' => 'unknown_action'], 404);
        }

        if (!$instance->can($ability, $user)) {
            return $this->json(['ok' => false, 'error' => (string) __('admin::explorer.forbidden')], 403);
        }

        return $this->guard(function () use ($instance, $request, $action): array {
            $folder = static fn (): ?string => ($v = (string) $request->input('folder', '')) === '' ? null : $v;

            return match ($action) {
                'folder.create' => ['folder' => $instance->createFolder($folder(), (string) $request->input('name', ''))],
                'folder.rename' => ['folder' => $instance->renameFolder((string) $request->input('id', ''), (string) $request->input('name', ''))],
                'folder.delete' => $this->done(static fn () => $instance->deleteFolder((string) $request->input('id', ''))),
                'upload' => $this->upload($instance, $request, $folder()),
                'file.rename' => ['file' => $instance->renameFile((string) $request->input('id', ''), (string) $request->input('name', ''))],
                'file.move' => ['file' => $instance->moveFile((string) $request->input('id', ''), $folder())],
                'file.replace' => ['file' => $instance->replaceFile((string) $request->input('id', ''), $this->single($request->file('file')))],
                'file.delete' => $this->done(static fn () => $instance->deleteFile((string) $request->input('id', ''))),
            };
        });
    }

    /**
     * Загрузка одного или нескольких файлов (поле files[] или file). Файлы, которые не приняты, попадают в errors,
     * остальные загружаются.
     *
     * @return array{files: list<array<string, mixed>>, errors: list<array{name: string, error: string}>}
     */
    private function upload(Provider $provider, Request $request, ?string $folder): array
    {
        $incoming = $request->file('files') ?? $request->file('file');
        $incoming = is_array($incoming) ? $incoming : ($incoming === null ? [] : [$incoming]);

        if ($incoming === []) {
            throw new ExplorerException((string) __('admin::explorer.no_files'));
        }

        $files = [];
        $errors = [];

        foreach ($incoming as $file) {
            if (!$file instanceof UploadedFileContract) {
                continue;
            }

            try {
                $files[] = $provider->upload($folder, $file);
            } catch (ExplorerException $e) {
                $errors[] = ['name' => $file->getClientOriginalName(), 'error' => $e->getMessage()];
            } catch (\Throwable $e) {
                $errors[] = ['name' => $file->getClientOriginalName(), 'error' => (string) __('admin::explorer.upload_failed')];
            }
        }

        return ['files' => $files, 'errors' => $errors];
    }

    private function single(mixed $file): UploadedFileContract
    {
        $file = is_array($file) ? ($file[0] ?? null) : $file;

        return $file instanceof UploadedFileContract ? $file : throw new ExplorerException((string) __('admin::explorer.no_files'));
    }

    /** @return array<string, never> */
    private function done(\Closure $work): array
    {
        $work();

        return [];
    }

    /** Выполняет действие и превращает исключения в JSON-ответ. */
    private function guard(\Closure $work): mixed
    {
        try {
            return $this->json(['ok' => true] + $work());
        } catch (ExplorerException $e) {
            return $this->json(['ok' => false, 'error' => $e->getMessage()], $e->status());
        } catch (\Throwable $e) {
            return $this->json(['ok' => false, 'error' => (string) __('admin::explorer.failed')], 500);
        }
    }

    /** @param array<string, mixed> $data */
    private function json(array $data, int $status = 200): mixed
    {
        return response((string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $status, ['Content-Type' => 'application/json; charset=utf-8']);
    }

    /** @return array{0: Admin, 1: Provider, 2: ?object} */
    private function open(Request $request, string $key): array
    {
        $provider = Explorer::provider($key) ?? abort(404);
        $user = $request->user((config('admin.guard') ?: null));

        abort_unless($provider->can('view', $user), 403);

        return [new Admin($request, $this->registry), $provider, $user];
    }
}
