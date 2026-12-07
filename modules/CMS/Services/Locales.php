<?php

declare(strict_types=1);

namespace Modules\CMS\Services;

use Modules\CMS\Support\Flags;
use Neo\Foundation\Runtime\Context;

/**
 * Языки сайта. Мастер-язык (по умолчанию `ru`) лежит в самой сущности, остальные включённые языки это переводы:
 * у каждой сущности в админке появляется отдельная вкладка с флагом на каждый включённый язык.
 *
 * Что включено, задаёт страница «Языки сайта» (настройки группы `locales`): язык по умолчанию и список языков на вывод.
 * Каталог доступных языков (`config cms.locales.catalog`) можно расширить: код => name, lang, flag, og.
 *
 * Адреса: мастер-язык без префикса (`/post/slug`), остальные с префиксом (`/en/post/slug`).
 * Язык текущего запроса лежит в Context (безопасно для Swoole: запросы не смешиваются).
 */
final class Locales
{
    private const CONTEXT = 'cms.locale';

    /**
     * Каталог языков: код => ['name' => родное название, 'flag' => код флага, 'lang' => папка переводов интерфейса, 'og' => og:locale].
     *
     * @return array<string, array{name: string, flag: string, lang: string, og: string}>
     */
    public static function catalog(): array
    {
        return (array) config('cms.locales.catalog', []);
    }

    /** Мастер-язык: язык самой сущности, адреса без префикса. */
    public static function default(): string
    {
        $code = strtolower(trim((string) Settings::get('locales.default', config('cms.default_locale', 'ru'))));

        return isset(self::catalog()[$code]) ? $code : (string) config('cms.default_locale', 'ru');
    }

    /**
     * Включённые языки на вывод без мастер-языка: именно на них в админке появляются вкладки переводов.
     *
     * @return list<string>
     */
    public static function enabled(): array
    {
        $raw = Settings::get('locales.enabled', []);
        $list = is_string($raw) ? (array) json_decode($raw, true) : (array) $raw;
        $default = self::default();
        $out = [];

        foreach ($list as $code) {
            $code = strtolower(trim((string) $code));

            if ($code !== '' && $code !== $default && isset(self::catalog()[$code]) && !in_array($code, $out, true)) {
                $out[] = $code;
            }
        }

        return $out;
    }

    /**
     * Мастер-язык и включённые языки подряд.
     *
     * @return list<string>
     */
    public static function all(): array
    {
        return [self::default(), ...self::enabled()];
    }

    public static function isEnabled(string $code): bool
    {
        return in_array($code, self::enabled(), true);
    }

    /** Показывать ли сущности без перевода на сайте: false (по умолчанию) отдаёт 404, чтобы не плодить дубли для поисковика. */
    public static function hideUntranslated(): bool
    {
        return (bool) Settings::get('locales.hide_untranslated', true);
    }

    /** @return array{name: string, flag: string, lang: string, og: string} */
    public static function info(string $code): array
    {
        return self::catalog()[$code] ?? ['name' => strtoupper($code), 'flag' => $code, 'lang' => $code, 'og' => $code];
    }

    public static function name(string $code): string
    {
        return self::info($code)['name'];
    }

    public static function flag(string $code, string $class = 'h-3.5 w-5 rounded-sm'): string
    {
        return Flags::svg(self::info($code)['flag'], $class, self::name($code));
    }

    /** Язык текущего запроса (мастер-язык, если запрос не на переводе). */
    public static function current(): string
    {
        return (string) Context::get(self::CONTEXT, self::default());
    }

    /** Запоминает язык запроса и переключает переводы интерфейса (__()) на него. */
    public static function use(string $code): void
    {
        Context::set(self::CONTEXT, $code);

        try {
            kernel(\Neo\Information\Lang\LangProcessor::class)->setLocale(self::info($code)['lang']);
        } catch (\Throwable) {
            # Процессор переводов недоступен (консоль, тесты): адреса и содержимое от него не зависят.
        }
    }

    /** Префикс адреса языка: '' у мастер-языка, '/en' у остальных. */
    public static function prefix(?string $code = null): string
    {
        $code ??= self::current();

        return $code === self::default() ? '' : '/' . $code;
    }

    /** Адрес на языке: url('/post/a', 'en') → '/en/post/a'. Корень сайта: url('/', 'en') → '/en'. */
    public static function url(string $path, ?string $code = null): string
    {
        $path = '/' . ltrim($path, '/');
        $prefix = self::prefix($code);

        return $path === '/' ? ($prefix === '' ? '/' : $prefix) : $prefix . $path;
    }

    /**
     * Разбирает адрес запроса: ['en', 'post/a'] для «en/post/a», [мастер-язык, 'post/a'] для «post/a».
     * Первый сегмент считается языком, только если он включён: «/about» остаётся страницей about.
     *
     * @return array{0: string, 1: string}
     */
    public static function split(string $path): array
    {
        $path = trim($path, '/');
        [$first, $rest] = array_pad(explode('/', $path, 2), 2, '');

        return self::isEnabled(strtolower($first)) ? [strtolower($first), $rest] : [self::default(), $path];
    }
}
