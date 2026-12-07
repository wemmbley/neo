<?php

declare(strict_types=1);

namespace Modules\CMS\Explorer;

use Modules\Admin\Explorer\ExplorerException;
use Modules\Admin\Explorer\Provider;
use Modules\CMS\Models\MediaFolder;
use Modules\CMS\Models\MediaItem;
use Modules\CMS\Support\FileNames;
use Neo\Information\Media\Exceptions\MediaException;
use Neo\Information\Media\Models\Media;
use Neo\Information\Persistence\Storage\Contracts\UploadedFileContract;

/**
 * Проводник медиабиблиотеки сайта. Структура:
 *   Корень
 *   ├── uploads              системная папка со значком: что загрузили пользователи сайта (например, из комментариев)
 *   ├── «Привязанные»        подборка без своей папки: файлы, которые принадлежат записям, страницам и другим сущностям
 *   └── ваши папки           обычные папки с файлами библиотеки
 *
 * Права: просмотр (media.view) у admin и root; всё остальное (загрузка, папки, переименование, перенос, правка, удаление)
 * media.manage, то есть только у root. Удалить можно и файл, привязанный к сущности: на сайте останется битая картинка,
 * как у любого удалённого файла.
 */
final class MediaProvider implements Provider
{
    /** Сколько файлов показывать в подборке «Привязанные». */
    private const ATTACHED_LIMIT = 300;

    private const IMAGE_EDIT = ['jpg', 'jpeg', 'png', 'webp'];
    private const ARCHIVES = ['zip', 'rar', '7z', 'gz', 'tar', 'tgz'];

    public function title(): string
    {
        return (string) __('cms::cms.media.title');
    }

    public function can(string $ability, ?object $user): bool
    {
        if ($user === null) {
            return false;
        }

        $permission = $ability === 'view' ? 'media.view' : 'media.manage';

        return $user->hasPermissionTo($permission) || (method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin());
    }

    // ------------------------------------------------------------------ чтение

    public function listing(?string $folder, string $query, string $sort): array
    {
        $uploads = MediaFolder::uploads();
        $tree = $this->tree();

        if ($folder === 'attached') {
            return [
                'folder' => $this->virtual(),
                'crumbs' => [['id' => null, 'name' => ''], ['id' => 'attached', 'name' => (string) __('cms::cms.media.attached'), 'kind' => 'virtual']],
                'folders' => [],
                'files' => $this->sorted($this->attachedFiles($query), $sort),
                'tree' => $tree,
            ];
        }

        $current = $folder === null ? null : $this->folder($folder);

        $folders = [];

        if ($current === null && $query === '') {
            $folders[] = $this->folderEntry($uploads);
            $folders[] = $this->virtual();
        }

        foreach ($this->in(MediaFolder::query(), 'parent_id', $current === null ? null : (int) $current->getKey())->orderBy('name')->get() as $row) {
            if ($current === null && $row->system === MediaFolder::UPLOADS) {
                continue;   // уже выведена первой
            }

            if ($query === '' || mb_stripos($row->name, $query) !== false) {
                $folders[] = $this->folderEntry($row);
            }
        }

        return [
            'folder' => $current === null ? null : $this->folderEntry($current),
            'crumbs' => $this->crumbs($current),
            'folders' => $folders,
            'files' => $this->sorted($this->folderFiles($current, $query), $sort),
            'tree' => $tree,
        ];
    }

    // ------------------------------------------------------------------ папки

    public function createFolder(?string $parent, string $name): array
    {
        $name = trim($name);
        $this->checkFolderName($name);

        if ($parent === 'attached') {
            throw new ExplorerException((string) __('cms::cms.media.error.virtual'));
        }

        $parentRow = $parent === null ? null : $this->folder($parent);
        $this->ensureUnique($name, $parentRow === null ? null : (int) $parentRow->getKey(), null);

        $folder = new MediaFolder();
        $folder->forceFill([
            'parent_id' => $parentRow === null ? null : (int) $parentRow->getKey(),
            'name' => $name,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ])->save();

        return $this->folderEntry($folder);
    }

    public function renameFolder(string $id, string $name): array
    {
        $folder = $this->folder($id);

        if ($folder->system !== null) {
            throw new ExplorerException((string) __('cms::cms.media.error.system'), 403);
        }

        $name = trim($name);
        $this->checkFolderName($name);
        $this->ensureUnique($name, $folder->parentId, (int) $folder->getKey());

        $folder->forceFill(['name' => $name, 'updated_at' => date('Y-m-d H:i:s')])->save();

        return $this->folderEntry($folder);
    }

    public function deleteFolder(string $id): void
    {
        $folder = $this->folder($id);

        if ($folder->system !== null) {
            throw new ExplorerException((string) __('cms::cms.media.error.system'), 403);
        }

        if ($this->count($folder) > 0) {
            throw new ExplorerException((string) __('cms::cms.media.error.not_empty'));
        }

        $folder->delete();
    }

    // ------------------------------------------------------------------ файлы

    public function upload(?string $folder, UploadedFileContract $file): array
    {
        if ($folder === 'attached') {
            throw new ExplorerException((string) __('cms::cms.media.error.virtual'));
        }

        $target = $folder === null ? null : $this->folder($folder);
        $original = $file->getClientOriginalName();

        if (($error = FileNames::fileError($original)) !== null) {
            throw new ExplorerException((string) __('cms::cms.media.error.file_' . $error));
        }

        $item = new MediaItem();
        $item->forceFill([
            'folder_id' => $target === null ? null : (int) $target->getKey(),
            'title' => FileNames::split($original)[0],
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ])->save();

        try {
            $media = $item->addMedia($file)->toMediaCollection('file');
        } catch (MediaException $e) {
            $item->delete();

            throw new ExplorerException($e->getMessage());
        } catch (\Throwable $e) {
            $item->delete();

            throw $e;
        }

        return $this->fileEntry($media);
    }

    public function renameFile(string $id, string $name): array
    {
        $media = $this->media($id);
        $name = trim($name);

        if (($error = FileNames::fileError($name)) !== null) {
            throw new ExplorerException((string) __('cms::cms.media.error.file_' . $error));
        }

        if ($name === $media->file_name) {
            return $this->fileEntry($media);
        }

        $disk = $media->disk();
        $from = $media->getDiskPath();
        $to = rtrim(dirname($from), '/\\') . '/' . $name;

        if ($disk->exists($to)) {
            throw new ExplorerException((string) __('cms::cms.media.error.exists'));
        }

        if ($disk->exists($from) && !$disk->move($from, $to)) {
            throw new ExplorerException((string) __('cms::cms.media.error.move_failed'));
        }

        $media->file_name = $name;
        $media->name = FileNames::split($name)[0];
        $media->save();

        return $this->fileEntry($media);
    }

    public function moveFile(string $id, ?string $folder): array
    {
        $media = $this->media($id);
        $owner = $media->model();

        if (!$owner instanceof MediaItem) {
            throw new ExplorerException((string) __('cms::cms.media.error.attached_move'));
        }

        if ($folder === 'attached') {
            throw new ExplorerException((string) __('cms::cms.media.error.virtual'));
        }

        $target = $folder === null ? null : $this->folder($folder);
        $owner->forceFill(['folder_id' => $target === null ? null : (int) $target->getKey(), 'updated_at' => date('Y-m-d H:i:s')])->save();

        return $this->fileEntry($media);
    }

    public function replaceFile(string $id, UploadedFileContract $file): array
    {
        $media = $this->media($id);
        $owner = $media->model();

        if ($owner === null || !method_exists($owner, 'addMedia')) {
            throw new ExplorerException((string) __('cms::cms.media.error.no_owner'));
        }

        $oldId = (int) $media->getKey();

        try {
            # Новый файл под тем же именем и в той же коллекции; у singleFile-коллекции старый файл заменяется сам.
            $fresh = $owner->addMedia($file)->usingFileName($media->file_name)->toMediaCollection($media->collection_name);
        } catch (MediaException $e) {
            throw new ExplorerException($e->getMessage());
        }

        $stale = Media::query()->where('id', $oldId)->first();
        $stale instanceof Media && $stale->forceDelete();

        return $this->fileEntry($fresh);
    }

    public function deleteFile(string $id): void
    {
        $media = $this->media($id);
        $owner = $media->model();

        $media->forceDelete();

        # Файл библиотеки владеет собственная строка: убираем и её. Файл сущности (обложка записи и т.п.) просто исчезает.
        $owner instanceof MediaItem && $owner->delete();
    }

    // ------------------------------------------------------------------ внутреннее

    /** where column = значение или IS NULL для корня (сравнение с NULL через = ничего не находит). */
    private function in(\Neo\Information\Persistence\ORM\Builder $query, string $column, ?int $value): \Neo\Information\Persistence\ORM\Builder
    {
        $value === null ? $query->whereNull($column) : $query->where($column, $value);

        return $query;
    }

    private function folder(string $id): MediaFolder
    {
        $folder = ctype_digit($id) ? MediaFolder::query()->where('id', (int) $id)->first() : null;

        return $folder instanceof MediaFolder ? $folder : throw new ExplorerException((string) __('cms::cms.media.error.no_folder'), 404);
    }

    private function media(string $id): Media
    {
        $media = ctype_digit($id) ? Media::query()->where('id', (int) $id)->first() : null;

        return $media instanceof Media ? $media : throw new ExplorerException((string) __('cms::cms.media.error.no_file'), 404);
    }

    private function checkFolderName(string $name): void
    {
        if (($error = FileNames::folderError($name)) !== null) {
            throw new ExplorerException((string) __('cms::cms.media.error.folder_' . $error));
        }
    }

    /** В одной папке два одинаковых имени папок не бывает (без учёта регистра). */
    private function ensureUnique(string $name, ?int $parent, ?int $exceptId): void
    {
        foreach ($this->in(MediaFolder::query(), 'parent_id', $parent)->get() as $row) {
            if ($exceptId !== (int) $row->getKey() && mb_strtolower($row->name) === mb_strtolower($name)) {
                throw new ExplorerException((string) __('cms::cms.media.error.folder_exists'));
            }
        }
    }

    private function count(MediaFolder $folder): int
    {
        return (int) MediaFolder::query()->where('parent_id', (int) $folder->getKey())->count()
            + (int) MediaItem::query()->where('folder_id', (int) $folder->getKey())->count();
    }

    /** @return array<string, mixed> */
    private function folderEntry(MediaFolder $folder): array
    {
        return [
            'id' => (string) $folder->getKey(),
            'parent' => $folder->parentId === null ? null : (string) $folder->parentId,
            'name' => $folder->name,
            'kind' => $folder->system === MediaFolder::UPLOADS ? 'uploads' : 'folder',
            'system' => $folder->system !== null,
            'count' => $this->count($folder),
        ];
    }

    /** @return array<string, mixed> */
    private function virtual(): array
    {
        return [
            'id' => 'attached',
            'parent' => null,
            'name' => (string) __('cms::cms.media.attached'),
            'kind' => 'virtual',
            'system' => true,
            'count' => (int) Media::query()->where('model_type', '!=', MediaItem::class)->count(),
        ];
    }

    /** @return list<array<string, mixed>> все папки для дерева слева */
    private function tree(): array
    {
        $out = [];

        foreach (MediaFolder::query()->orderBy('sort')->orderBy('name')->get() as $row) {
            $out[] = $this->folderEntry($row);
        }

        $out[] = $this->virtual();

        return $out;
    }

    /** @return list<array{id: ?string, name: string, kind?: string}> */
    private function crumbs(?MediaFolder $current): array
    {
        $chain = [];

        for ($row = $current, $guard = 0; $row instanceof MediaFolder && $guard < 50; $guard++) {
            array_unshift($chain, ['id' => (string) $row->getKey(), 'name' => $row->name, 'kind' => $row->system === MediaFolder::UPLOADS ? 'uploads' : 'folder']);
            $row = $row->parentId === null ? null : MediaFolder::query()->where('id', $row->parentId)->first();
        }

        return [['id' => null, 'name' => ''], ...$chain];
    }

    /** @return list<array<string, mixed>> */
    private function folderFiles(?MediaFolder $folder, string $query): array
    {
        $items = $this->in(MediaItem::query(), 'folder_id', $folder === null ? null : (int) $folder->getKey())->get();
        $ids = [];

        foreach ($items as $item) {
            $ids[] = (int) $item->getKey();
        }

        if ($ids === []) {
            return [];
        }

        $media = Media::query()->where('model_type', MediaItem::class)->whereIn('model_id', $ids);
        $query !== '' && $media->where('file_name', 'like', '%' . $query . '%');

        $out = [];

        foreach ($media->get() as $row) {
            $out[] = $this->fileEntry($row);
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function attachedFiles(string $query): array
    {
        $media = Media::query()->where('model_type', '!=', MediaItem::class)->orderBy('id', 'desc')->limit(self::ATTACHED_LIMIT);
        $query !== '' && $media->where('file_name', 'like', '%' . $query . '%');

        $out = [];

        foreach ($media->get() as $row) {
            $out[] = $this->fileEntry($row);
        }

        return $out;
    }

    /**
     * @param list<array<string, mixed>> $files
     * @return list<array<string, mixed>>
     */
    private function sorted(array $files, string $sort): array
    {
        usort($files, static fn (array $a, array $b): int => match ($sort) {
            'date' => strcmp((string) $b['created_at'], (string) $a['created_at']) ?: ((int) $b['id'] <=> (int) $a['id']),
            'size' => (int) $b['size'] <=> (int) $a['size'],
            'type' => strcmp((string) $a['ext'], (string) $b['ext']) ?: strcasecmp((string) $a['name'], (string) $b['name']),
            default => strcasecmp((string) $a['name'], (string) $b['name']),
        });

        return $files;
    }

    /** @return array<string, mixed> */
    private function fileEntry(Media $media): array
    {
        $ext = strtolower(pathinfo($media->file_name, PATHINFO_EXTENSION));
        $type = $media->type();
        $type = in_array($type, ['image', 'video', 'audio'], true) ? $type : (in_array($ext, self::ARCHIVES, true) ? 'archive' : (in_array($ext, ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt', 'md', 'ppt', 'pptx'], true) ? 'document' : 'other'));
        $isImage = $type === 'image';
        $library = $media->model_type === MediaItem::class;

        return [
            'id' => (string) $media->getKey(),
            'name' => $media->file_name,
            'ext' => $ext,
            'mime' => $media->mime_type,
            'size' => $media->size,
            'url' => $media->getUrl(),
            'thumb' => $isImage && $media->hasGeneratedConversion('thumb') ? $media->getUrl('thumb') : null,
            'width' => $media->width,
            'height' => $media->height,
            'type' => $type,
            'created_at' => $media->created_at === null ? null : substr($media->created_at, 0, 16),
            'owner' => $library ? null : substr((string) strrchr('\\' . $media->model_type, '\\'), 1) . ' #' . $media->model_id,
            'editable' => $isImage && in_array($ext, self::IMAGE_EDIT, true),
            'movable' => $library,
        ];
    }
}
