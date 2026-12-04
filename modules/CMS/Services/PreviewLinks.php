<?php

declare(strict_types=1);

namespace Modules\CMS\Services;

use Modules\CMS\Models\PreviewToken;
use Neo\Information\Persistence\ORM\Model;

/**
 * Приватные ссылки предпросмотра: черновик можно показать кому угодно, не публикуя.
 * Токен случайный (160 бит), в БД лежит только его sha256, поэтому из дампа базы рабочую ссылку не получить.
 * Ссылка живёт ограниченное время (cms.preview.ttl_hours) и закрывается от индексации.
 */
final class PreviewLinks
{
    /**
     * Создаёт ссылку. Токен возвращается один раз: потом его восстановить нельзя, только выдать новый.
     *
     * @return array{token: string, expires_at: string}
     */
    public function create(Model $entity, ?int $userId, ?int $ttlHours = null): array
    {
        $ttlHours ??= max(1, (int) config('cms.preview.ttl_hours', 168));
        $token = bin2hex(random_bytes(20));
        $expires = date('Y-m-d H:i:s', time() + $ttlHours * 3600);

        # Просроченные ссылки больше не нужны.
        PreviewToken::query()->where('expires_at', '<', date('Y-m-d H:i:s'))->delete();

        $row = new PreviewToken();
        $row->forceFill([
            'previewable_type' => $entity::class,
            'previewable_id' => (int) $entity->getKey(),
            'token_hash' => self::hash($token),
            'expires_at' => $expires,
            'created_by' => $userId,
            'created_at' => date('Y-m-d H:i:s'),
        ])->save();

        return ['token' => $token, 'expires_at' => $expires];
    }

    /** Действующий токен по тексту из адреса (или null: нет такого или просрочен). */
    public function resolve(string $token): ?PreviewToken
    {
        if (preg_match('/^[a-f0-9]{40}$/', $token) !== 1) {
            return null;
        }

        $row = PreviewToken::query()->where('token_hash', self::hash($token))->first();

        return $row instanceof PreviewToken && strtotime($row->expiresAt) > time() ? $row : null;
    }

    /** Отзывает все ссылки сущности. */
    public function revokeAll(Model $entity): void
    {
        PreviewToken::query()
            ->where('previewable_type', $entity::class)
            ->where('previewable_id', (int) $entity->getKey())
            ->delete();
    }

    public static function url(string $token): string
    {
        return '/preview/' . $token;
    }

    private static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
