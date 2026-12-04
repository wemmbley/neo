<?php

declare(strict_types=1);

namespace Modules\CMS\Support;

/**
 * Оценка SEO записи 0..100 по набору простых проверок. Правила описаны данными (rules()), поэтому один и тот же
 * набор считает и сервер (этот класс, итоговая оценка и тесты), и браузер («на лету» в сайдбаре админки):
 * JS получает rules() как JSON и применяет те же пороги.
 *
 * Проверка: 'range' (длина строки: полные баллы в [min, max], половина в мягкой зоне soft), 'present' (поле не пусто),
 * 'indexable' (страница не закрыта от индексации), 'slug' (адрес не длиннее max), 'min' (число не меньше min).
 */
final class SeoScorer
{
    public const OK = 'ok';
    public const WARN = 'warn';
    public const FAIL = 'fail';

    /**
     * @return list<array{key: string, field: string, fallback?: string, type: string, points: int, min?: int, max?: int, soft?: array{int, int}}>
     */
    public static function rules(): array
    {
        return [
            ['key' => 'title', 'field' => 'seo_title', 'fallback' => 'title', 'type' => 'range', 'min' => 30, 'max' => 60, 'soft' => [15, 70], 'points' => 25],
            ['key' => 'description', 'field' => 'seo_description', 'type' => 'range', 'min' => 70, 'max' => 160, 'soft' => [40, 200], 'points' => 25],
            ['key' => 'og_title', 'field' => 'seo_og_title', 'type' => 'present', 'points' => 10],
            ['key' => 'og_description', 'field' => 'seo_og_description', 'type' => 'present', 'points' => 10],
            ['key' => 'robots', 'field' => 'seo_robots', 'type' => 'indexable', 'points' => 10],
            ['key' => 'slug', 'field' => 'slug', 'type' => 'slug', 'max' => 75, 'points' => 10],
            ['key' => 'content', 'field' => 'words', 'type' => 'min', 'min' => 300, 'points' => 10],
        ];
    }

    /**
     * @param array<string, mixed> $values seo_title, seo_description, seo_og_title, seo_og_description, seo_robots, slug, title, words
     * @param list<string>         $skip   ключи проверок, которые к сущности не относятся (у термина нет текста: 'content');
     *                                     оценка пересчитывается на оставшиеся так, чтобы максимум остался 100
     * @return array{score: int, level: string, checks: list<array{key: string, status: string, points: int, max: int}>}
     */
    public static function score(array $values, array $skip = []): array
    {
        $checks = [];
        $total = 0;
        $max = 0;

        foreach (self::rules() as $rule) {
            if (in_array($rule['key'], $skip, true)) {
                continue;
            }

            $status = self::evaluate($rule, $values);
            $points = match ($status) {
                self::OK => $rule['points'],
                self::WARN => intdiv($rule['points'], 2),
                default => 0,
            };

            $total += $points;
            $max += $rule['points'];
            $checks[] = ['key' => $rule['key'], 'status' => $status, 'points' => $points, 'max' => $rule['points']];
        }

        $total = $max > 0 ? (int) round($total * 100 / $max) : 0;

        return ['score' => $total, 'level' => self::level($total), 'checks' => $checks];
    }

    /** Цвет полосы: красный до 40, жёлтый до 70, дальше зелёный. */
    public static function level(int $score): string
    {
        return $score < 40 ? 'bad' : ($score < 70 ? 'mid' : 'good');
    }

    /** @param array<string, mixed> $rule @param array<string, mixed> $values */
    private static function evaluate(array $rule, array $values): string
    {
        $value = $values[$rule['field']] ?? null;

        if (($value === null || $value === '') && isset($rule['fallback'])) {
            $value = $values[$rule['fallback']] ?? null;
        }

        return match ($rule['type']) {
            'range' => self::range((int) mb_strlen(trim((string) $value)), $rule),
            'present' => trim((string) $value) !== '' ? self::OK : self::FAIL,
            'indexable' => str_contains(strtolower((string) $value), 'noindex') ? self::FAIL : self::OK,
            'slug' => trim((string) $value) === '' ? self::FAIL : (strlen((string) $value) <= (int) $rule['max'] ? self::OK : self::WARN),
            'min' => (int) $value >= (int) $rule['min'] ? self::OK : ((int) $value > 0 ? self::WARN : self::FAIL),
            default => self::FAIL,
        };
    }

    /** @param array<string, mixed> $rule */
    private static function range(int $length, array $rule): string
    {
        if ($length === 0) {
            return self::FAIL;
        }

        if ($length >= $rule['min'] && $length <= $rule['max']) {
            return self::OK;
        }

        return $length >= $rule['soft'][0] && $length <= $rule['soft'][1] ? self::WARN : self::FAIL;
    }
}
