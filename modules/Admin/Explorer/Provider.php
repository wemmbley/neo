<?php

declare(strict_types=1);

namespace Modules\Admin\Explorer;

use Neo\Information\Persistence\Storage\Contracts\UploadedFileContract;

/**
 * Источник данных для проводника (Explorer). Проводник это универсальный файловый менеджер админки: папки, файлы,
 * загрузка, переименование, перенос, правка изображений, контекстное меню. Что именно лежит в папках, решает провайдер:
 * медиабиблиотека CMS, диск Storage, файлы заказов и т.д. Модуль регистрирует провайдер одной строкой:
 *
 *     Explorer::register('media', MediaProvider::class);   // проводник откроется по /admin/explorer/media
 *
 * Идентификаторы папок и файлов это строки, смысл их знает только провайдер. null вместо id папки означает корень.
 * Любая ошибка бросается как ExplorerException (текст и HTTP-код показываются в интерфейсе).
 *
 * Запись папки (folder):
 *   id, parent (?id), name, kind ('folder' | 'uploads' | 'virtual'), system (bool: переименовать и удалить нельзя),
 *   count (?int, сколько внутри). kind 'uploads' рисуется папкой со своим значком (загрузки пользователей),
 *   'virtual' это подборка без своего каталога (в неё нельзя загружать).
 *
 * Запись файла (file):
 *   id, name (с расширением), ext, mime, size (байт), url, thumb (?url превью), width/height (?int), type
 *   ('image' | 'video' | 'audio' | 'document' | 'archive' | 'other'), created_at (?string), owner (?string, чей файл),
 *   editable (bool: можно править в редакторе изображений), movable (bool: можно переносить между папками).
 */
interface Provider
{
    /** Заголовок страницы проводника. */
    public function title(): string;

    /**
     * Разрешено ли действие пользователю: view, upload, createFolder, rename, move, edit (редактор изображений), delete.
     * Проводник показывает и разрешает только то, что провайдер разрешил.
     */
    public function can(string $ability, ?object $user): bool;

    /**
     * Содержимое папки.
     *
     * @param string $query текст поиска по именам (пусто: без фильтра)
     * @param string $sort  name | date | size | type
     * @return array{folder: ?array<string, mixed>, crumbs: list<array{id: ?string, name: string}>, folders: list<array<string, mixed>>, files: list<array<string, mixed>>, tree: list<array<string, mixed>>}
     */
    public function listing(?string $folder, string $query, string $sort): array;

    /** @return array<string, mixed> запись созданной папки */
    public function createFolder(?string $parent, string $name): array;

    /** @return array<string, mixed> */
    public function renameFolder(string $id, string $name): array;

    public function deleteFolder(string $id): void;

    /** @return array<string, mixed> запись загруженного файла */
    public function upload(?string $folder, UploadedFileContract $file): array;

    /** Новое имя целиком, с расширением. Расширение менять можно: интерфейс предупреждает, сервер только проверяет допустимость. @return array<string, mixed> */
    public function renameFile(string $id, string $name): array;

    /** @return array<string, mixed> */
    public function moveFile(string $id, ?string $folder): array;

    /** Заменяет содержимое файла (результат редактора изображений). @return array<string, mixed> запись файла (id может измениться) */
    public function replaceFile(string $id, UploadedFileContract $file): array;

    public function deleteFile(string $id): void;
}
