<?php

declare(strict_types=1);

namespace Modules\CMS\Services;

/** Подписи авторов (email) по ID: модель пользователя берётся из конфигурации auth, CMS её не знает. */
final class Authors
{
    /**
     * @param list<int> $ids
     * @return array<int, string>
     */
    public static function emails(array $ids): array
    {
        $class = config('auth.providers.users.model');

        if ($ids === [] || !is_string($class) || !class_exists($class)) {
            return [];
        }

        $out = [];

        foreach ($class::query()->whereIn('id', array_values(array_unique($ids)))->get() as $user) {
            $out[(int) $user->getKey()] = (string) $user->getAttribute('email');
        }

        return $out;
    }
}
