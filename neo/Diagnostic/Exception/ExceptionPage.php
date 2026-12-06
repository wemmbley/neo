<?php

declare(strict_types=1);

namespace Neo\Diagnostic\Exception;

use Neo\Diagnostic\Profiler\Profiler;
use Neo\Presentation\View\View;
use Throwable;

/** Собирает данные и рендерит HTML-страницу исключения Neo Diagnostic (только при app.debug). */
final class ExceptionPage
{
    private const int JSON = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
        | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR;

    public static function render(Throwable $exception, int $status, string $statusText): string
    {
        # Профиль снимается первым: сборка самой страницы в него не должна попасть.
        $profile = self::profile();

        $payload = ExceptionTrace::from($exception);
        $payload['status'] = $status;
        $payload['status_text'] = $statusText;
        $payload['request'] = RequestInfo::capture();
        $payload['env'] = RequestInfo::environment();
        $payload['profile'] = $profile;

        return View::render('diagnostic::ExceptionPage', [
            'title' => $payload['short'] . ' · ' . $status,
            'payload' => (string) json_encode($payload, self::JSON),
            'viewer' => self::script('neo-profile-view.js'),
            'exporter' => self::script('neo-profile-export.js'),
        ]);
    }

    /** @return array<string, mixed>|null */
    private static function profile(): ?array
    {
        try {
            return Profiler::instance()->snapshot();
        } catch (Throwable $e) {
            return ['mode' => 'none', 'reports' => [], 'deep' => null, 'failure' => $e::class . ': ' . $e->getMessage()];
        }
    }

    /** Скрипты из public/Resources/JS (график профиля и выгрузка для ИИ) встраиваются в страницу: она не должна зависеть от раздачи статики. */
    private static function script(string $name): string
    {
        $file = base_path('public/Resources/JS/' . $name);

        return is_file($file) ? str_replace('</script', '<\\/script', (string) file_get_contents($file)) : '';
    }
}
