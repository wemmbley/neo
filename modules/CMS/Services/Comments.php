<?php

declare(strict_types=1);

namespace Modules\CMS\Services;

use Modules\CMS\Models\Comment;
use Modules\CMS\Models\Page;
use Modules\CMS\Models\Post;
use Neo\Information\Persistence\Database\Facades\DB;
use Neo\Information\Persistence\ORM\Model;

/**
 * Приём и модерация комментариев.
 *
 * Правила приёма (настройки группы «comments»):
 *  - включены ли комментарии для вида сущности (posts_enabled, pages_enabled) и не запрещены ли они у этой сущности;
 *  - moderate_all: все комментарии сначала на модерацию;
 *  - auto_approve_registered: комментарий зарегистрированного пользователя публикуется сразу;
 *  - moderate_first: первый комментарий автора (по email или пользователю) на модерацию;
 *  - защита: скрытое поле-ловушка, лимит по IP (rate_limit за 10 минут), повтор одного и того же текста, глубина ответов (max_depth).
 */
final class Comments
{
    /** Окно лимита по IP, секунд. */
    private const WINDOW = 600;

    /** Вид сущности в запросе => класс модели и ключ настройки «включено». */
    public const TYPES = [
        'post' => [Post::class, 'posts_enabled'],
        'page' => [Page::class, 'pages_enabled'],
    ];

    /**
     * Принимает комментарий. Результат: ['ok' => bool, 'code' => 201|403|404|422|429, 'status' => ?string, 'errors' => array, 'comment' => ?Comment].
     *
     * @param array<string, mixed> $input type, id, parent_id, name, email, body, website (ловушка)
     */
    public function submit(array $input, ?object $user, string $ip, ?string $userAgent): array
    {
        $type = (string) ($input['type'] ?? '');

        if (!isset(self::TYPES[$type])) {
            return $this->fail(404, ['type' => 'unknown']);
        }

        [$class, $enabledKey] = self::TYPES[$type];
        $entity = $class::query()->withoutTrashed()->where('id', (int) ($input['id'] ?? 0))->first();

        if (!$entity instanceof Model || !$entity->isVisible()) {
            return $this->fail(404, ['id' => 'not_found']);
        }

        $settings = Settings::group('comments');

        if (!(bool) ($settings[$enabledKey] ?? false) || (new CommentLocks())->isLocked($entity)) {
            return $this->fail(403, ['comments' => 'disabled']);
        }

        # Поле-ловушка: человек его не видит, бот заполняет. Делаем вид, что приняли, но сохраняем как спам.
        $trap = trim((string) ($input['website'] ?? '')) !== '';

        $body = trim((string) ($input['body'] ?? ''));
        $name = trim((string) ($input['name'] ?? ''));
        $email = strtolower(trim((string) ($input['email'] ?? '')));
        $errors = [];

        if (mb_strlen($body) < 2 || mb_strlen($body) > 5000) {
            $errors['body'] = 'length';
        }

        if ($user === null) {
            mb_strlen($name) < 2 || mb_strlen($name) > 80 ? $errors['name'] = 'length' : null;
            filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 190 ? $errors['email'] = 'invalid' : null;
        }

        if ($errors !== []) {
            return $this->fail(422, $errors);
        }

        $parentId = null;

        if (($input['parent_id'] ?? '') !== '' && $input['parent_id'] !== null) {
            $parentId = $this->validParent((int) $input['parent_id'], $entity, (int) ($settings['max_depth'] ?? 3));

            if ($parentId === null) {
                return $this->fail(422, ['parent_id' => 'invalid']);
            }
        }

        $limit = max(1, (int) ($settings['rate_limit'] ?? 5));
        $since = date('Y-m-d H:i:s', time() - self::WINDOW);

        if (!$trap && Comment::query()->where('ip', $ip)->where('created_at', '>=', $since)->count() >= $limit) {
            return $this->fail(429, ['rate' => 'too_many']);
        }

        if (!$trap && Comment::query()->where('ip', $ip)->where('body', $body)->where('commentable_type', $entity::class)->where('commentable_id', (int) $entity->getKey())->where('created_at', '>=', $since)->count() > 0) {
            return $this->fail(422, ['body' => 'duplicate']);
        }

        $status = $trap ? Comment::SPAM : $this->initialStatus($settings, $user, $email);

        $comment = new Comment();
        $comment->forceFill([
            'commentable_type' => $entity::class,
            'commentable_id' => (int) $entity->getKey(),
            'parent_id' => $parentId,
            'user_id' => $user === null ? null : (int) $user->getKey(),
            'author_name' => $user === null ? $name : (string) ($user->getAttribute('name') ?? $user->getAttribute('email')),
            'author_email' => $user === null ? $email : (string) $user->getAttribute('email'),
            'body' => $body,
            'status' => $status,
            'ip' => $ip,
            'user_agent' => $userAgent === null ? null : mb_substr($userAgent, 0, 255),
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ])->save();

        return ['ok' => true, 'code' => 201, 'status' => $status, 'errors' => [], 'comment' => $comment];
    }

    /**
     * Начальный статус по настройкам: на модерацию или сразу опубликован.
     *
     * @param array<string, mixed> $settings
     */
    public function initialStatus(array $settings, ?object $user, string $email): string
    {
        if ((bool) ($settings['moderate_all'] ?? true)) {
            return Comment::PENDING;
        }

        if ($user !== null && (bool) ($settings['auto_approve_registered'] ?? false)) {
            return Comment::APPROVED;
        }

        if ((bool) ($settings['moderate_first'] ?? true)) {
            $query = Comment::query()->where('status', Comment::APPROVED);
            $user !== null ? $query->where('user_id', (int) $user->getKey()) : $query->where('author_email', $email);

            return $query->count() > 0 ? Comment::APPROVED : Comment::PENDING;
        }

        return Comment::APPROVED;
    }

    /** Меняет статус комментария (модерация). Возвращает false для неизвестного статуса. */
    public function setStatus(Comment $comment, string $status): bool
    {
        if (!in_array($status, Comment::STATUSES, true)) {
            return false;
        }

        $comment->forceFill(['status' => $status, 'updated_at' => date('Y-m-d H:i:s')])->save();

        return true;
    }

    /** Сколько комментариев ждёт модерации (для бейджа в меню). */
    public function pendingCount(): int
    {
        try {
            return (int) Comment::query()->where('status', Comment::PENDING)->count();
        } catch (\Throwable) {
            return 0;   // таблицы ещё нет
        }
    }

    /**
     * Опубликованные комментарии сущности деревом: каждая запись содержит children.
     *
     * @return list<array<string, mixed>>
     */
    public function tree(Model $entity): array
    {
        $rows = Comment::query()
            ->where('commentable_type', $entity::class)
            ->where('commentable_id', (int) $entity->getKey())
            ->where('status', Comment::APPROVED)
            ->orderBy('id')
            ->get();

        $byParent = [];

        foreach ($rows as $row) {
            $byParent[(int) ($row->parentId ?? 0)][] = $row;
        }

        $build = function (int $parent) use (&$build, $byParent): array {
            $out = [];

            foreach ($byParent[$parent] ?? [] as $row) {
                $out[] = [
                    'id' => (int) $row->getKey(),
                    'author' => (string) $row->authorName,
                    'body' => $row->body,
                    'created_at' => $row->createdAt,
                    'children' => $build((int) $row->getKey()),
                ];
            }

            return $out;
        };

        return $build(0);
    }

    /** Родитель должен быть опубликованным комментарием той же сущности, глубина не больше max_depth. */
    private function validParent(int $parentId, Model $entity, int $maxDepth): ?int
    {
        $parent = Comment::query()->where('id', $parentId)->first();

        if (!$parent instanceof Comment || $parent->status !== Comment::APPROVED
            || $parent->commentableType !== $entity::class || $parent->commentableId !== (int) $entity->getKey()) {
            return null;
        }

        $depth = 1;
        $cursor = $parent;

        while ($cursor->parentId !== null && $depth < 50) {
            $cursor = Comment::query()->where('id', $cursor->parentId)->first();

            if (!$cursor instanceof Comment) {
                break;
            }

            $depth++;
        }

        return $depth >= max(1, $maxDepth) ? null : $parentId;
    }

    /**
     * @param array<string, string> $errors
     * @return array{ok: false, code: int, status: null, errors: array<string, string>, comment: null}
     */
    private function fail(int $code, array $errors): array
    {
        return ['ok' => false, 'code' => $code, 'status' => null, 'errors' => $errors, 'comment' => null];
    }
}
