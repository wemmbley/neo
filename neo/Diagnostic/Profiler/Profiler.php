<?php

declare(strict_types=1);

namespace Neo\Diagnostic\Profiler;

use Neo\Foundation\Runtime\Runtime;
use Neo\Network\Http\Request;
use Neo\Network\Http\Response;
use Throwable;

/**
 * Профилировщик приложения. Доступ через хелпер profiler().
 *
 * Два режима:
 *  - container (по умолчанию при APP_PROFILER=true): статистика резолва и вызова сервисов контейнера;
 *  - xhprof («глубокий»): профиль всех PHP-функций через расширение xhprof, с деревом вызовов.
 *
 *     profiler()->deep();      // перейти в xhprof, иначе ProfilerException с причиной
 *     profiler()->stats();     // числа контейнера
 *     profiler()->report();    // отчёт текущего режима
 *     profiler()->dump();      // dd() отчёта
 *
 * Глубокий режим можно включить и без кода: PROFILER_DEEP=always (каждый запрос) или armed (только роуты,
 * которые взвёл администратор во вкладке «Профилировщик»). Профили запросов сохраняет {@see ProfileStore}.
 */
final class Profiler
{
    private static ?self $instance = null;

    /** @var array<string, mixed>|null */
    private ?array $deepReport = null;

    public static function instance(): self
    {
        return self::$instance ??= new self();
    }

    /** Для тестов и долгоживущих процессов. */
    public static function forget(): void
    {
        self::$instance = null;
        Xhprof::reset();
    }

    public function enabled(): bool
    {
        try {
            # До загрузки ядра config() ещё нет: смотрим то же значение в окружении и .env.
            if (!function_exists('config')) {
                return Standalone::enabled();
            }

            return filter_var(config('profiler.enabled', config('app.profiler', false)), FILTER_VALIDATE_BOOL);
        } catch (Throwable) {
            return false;
        }
    }

    /** Режим автозапуска xhprof из конфига: off, armed, always. */
    public function deepSetting(): string
    {
        $value = config('profiler.deep', 'armed');

        return match (true) {
            $value === true, in_array(strtolower((string) $value), ['1', 'true', 'on', 'always', 'yes'], true) => 'always',
            $value === false, in_array(strtolower((string) $value), ['0', 'false', 'off', 'no', ''], true) => 'off',
            default => 'armed',
        };
    }

    /** xhprof сейчас собирает (или уже собрал) профиль этого запроса. */
    public function isDeep(): bool
    {
        return Xhprof::running() || Xhprof::data() !== null;
    }

    /** off — профилировщик выключен; container; xhprof. */
    public function mode(): string
    {
        return match (true) {
            !$this->enabled() => 'off',
            $this->isDeep() => 'xhprof',
            default => 'container',
        };
    }

    /**
     * Переключает профилировщик в режим xhprof: дальше собирается профиль всех PHP-функций.
     *
     * @throws ProfilerException профилировщик выключен, нет расширения, нет функции или рантайм не поддерживает
     */
    public function deep(): static
    {
        if (!$this->enabled()) {
            throw ProfilerException::disabled();
        }

        if (class_exists(Runtime::class) && Runtime::capabilities()->concurrentRequestsPerWorker()) {
            throw ProfilerException::unsupportedRuntime();
        }

        Xhprof::start('manual');

        return $this;
    }

    /**
     * Состояние глубокого режима: установлено ли расширение, что мешает, как запущен.
     *
     * @return array{configured: string, available: bool, driver: ?string, version: ?string, problem: ?string, running: bool, origin: string, error: ?string}
     */
    public function status(): array
    {
        $x = Xhprof::status();

        return [
            'configured' => $this->deepSetting(),
            'available' => $x['available'],
            'driver' => $x['driver'],
            'version' => $x['version'],
            'problem' => $x['problem'],
            'running' => Xhprof::running(),
            'origin' => Xhprof::origin(),
            'error' => Xhprof::error(),
        ];
    }

    /**
     * Числа контейнера (то, что раньше печатала profiler()).
     *
     * @return array<string, mixed>|null null, если контейнер не профилируется (APP_PROFILER=false)
     */
    public function stats(): ?array
    {
        return kernel()->getContainer()->getProfiler()?->getStatistics();
    }

    /**
     * Отчёты текущего запроса. Глубокий отчёт останавливает xhprof: всё, что выполнится позже, в него не войдёт.
     *
     * @return array<string, array<string, mixed>> ключи: xhprof, container
     */
    public function reports(): array
    {
        $out = [];

        if ($this->isDeep()) {
            $out['xhprof'] = $this->deepReport();
        }

        $container = $this->enabled() ? kernel()->getContainer()->getProfiler() : null;

        if ($container !== null) {
            $out['container'] = ProfileAnalyzer::fromContainer($container);
        }

        return $out;
    }

    /** Самый подробный отчёт: xhprof, если он есть, иначе контейнер. */
    public function report(): ?array
    {
        $reports = $this->reports();

        return $reports['xhprof'] ?? $reports['container'] ?? null;
    }

    public function dump(): void
    {
        $report = $this->report();

        function_exists('dd') ? dd($report ?? 'Профилировщик выключен (APP_PROFILER=false).') : var_dump($report);
    }

    /**
     * Данные для вкладки страницы исключения; null, если профилировщик выключен.
     *
     * @return array<string, mixed>|null
     */
    public function snapshot(): ?array
    {
        if (!$this->enabled()) {
            return null;
        }

        try {
            $reports = $this->reports();
        } catch (Throwable $e) {
            $reports = [];
            Xhprof::fail($e->getMessage());
        }

        return [
            'mode' => isset($reports['xhprof']) ? 'xhprof' : (isset($reports['container']) ? 'container' : 'none'),
            'reports' => $reports,
            'deep' => $this->status(),
        ];
    }

    /** Вызывается ядром в конце каждого запроса: сохраняет профиль, если xhprof его собирал. */
    public static function finishRequest(Request $request, ?Response $response): void
    {
        if (!Xhprof::running() && Xhprof::data() === null) {
            return;
        }

        self::instance()->finish($request, $response);
    }

    public function finish(Request $request, ?Response $response): void
    {
        try {
            $raw = Xhprof::stop();
            $origin = Xhprof::origin();

            if ($raw === [] || !$this->enabled() || !filter_var(config('profiler.store', true), FILTER_VALIDATE_BOOL)) {
                return;
            }

            $path = trim($request->path(), '/');

            if ($this->ignored($path)) {
                return;
            }

            $uri = $request->route()?->uri();
            $store = ProfileStore::fromConfig();
            $key = ProfileStore::key($request->method(), $uri);

            # Профиль по взведённому роуту: считаем только тот запрос, что попал в этот самый роут.
            if ($origin === 'armed' && !Arms::consume($store->dir(), $key)) {
                return;
            }

            if ($origin === 'always') {
                $sample = (float) config('profiler.sample', 1.0);

                if ($sample < 1.0 && mt_rand() / mt_getrandmax() > $sample) {
                    return;
                }
            }

            $store->save($request->method(), $uri, $this->deepReport(), [
                'status' => $response?->getStatusCode() ?? 0,
                'url' => '/' . $path,
                'origin' => $origin,
            ]);
        } catch (Throwable $e) {
            error_log('[profiler] профиль не сохранён: ' . $e::class . ': ' . $e->getMessage());
        } finally {
            Xhprof::reset();
            $this->deepReport = null;
        }
    }

    /** @return array<string, mixed> */
    private function deepReport(): array
    {
        if ($this->deepReport !== null) {
            return $this->deepReport;
        }

        $raw = Xhprof::running() ? Xhprof::stop() : (Xhprof::data() ?? []);

        return $this->deepReport = ProfileAnalyzer::fromXhprof($raw, [
            'base' => base_path(),
            'driver' => Xhprof::driver(),
            'version' => Xhprof::status()['version'],
        ]);
    }

    private function ignored(string $path): bool
    {
        $admin = trim((string) config('admin.url', 'admin'), '/');
        $patterns = (array) config('profiler.ignore', ['Resources/*', 'favicon.ico']);
        $patterns[] = $admin . '/monitoring/profiler*';
        $patterns[] = $admin . '/monitoring/analytics/profiler*';

        foreach ($patterns as $pattern) {
            if (fnmatch(trim((string) $pattern, '/'), $path)) {
                return true;
            }
        }

        return false;
    }
}
