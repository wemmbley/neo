<?php

declare(strict_types=1);

namespace Neo\Presentation\View;

use Neo\Diagnostic\DebugBar\DebugBar;
use Neo\Information\Cache\Cache;
use Neo\Information\Cache\Contracts\CacheStoreContract;
use Neo\Information\Cache\Contracts\PrefixFlushableContract;
use Neo\Information\Memory\Ram\Ram;
use Neo\Presentation\View\Directives\BasicDirective;
use Neo\Presentation\View\Exceptions\ViewException;
use Neo\Presentation\View\Transfers\ConfigTransfer;
use Throwable;

/**
 * Находит шаблон, компилирует (с кэшем), выполняет и хранит рантайм-состояние
 * одного рендера: стеки @push, слоты, фрагменты, циклы, @once.
 *
 * Скомпилированный шаблон исполняется внутри этого объекта, поэтому в нём
 * доступен $this->e(), $this->includeView() и остальные публичные хелперы ниже.
 */
class Renderer
{
    /** @var list<Loop> */
    private array $loops = [];

    /** @var array<string, list<string>> имя стека => накопленные куски */
    private array $stacks = [];

    /** @var array<string, string> секции @section (первая объявленная побеждает: дочерняя важнее родительской) */
    private array $sections = [];

    /** @var list<string> имена открытых @section */
    private array $sectionOpen = [];

    /** @var list<array{0: string, 1: array}|null> по кадру на выполняемый шаблон: родитель из @extends */
    private array $extendFrames = [];

    /** @var list<string> имена открытых @push */
    private array $pushOpen = [];

    /** @var array<string, true> */
    private array $onceKeys = [];

    /** @var array<string, string> слоты для ближайшего @include */
    private array $pendingSlots = [];

    /** @var list<array{0: string, 1: array}> открытые @slot: имя + отложенные слоты */
    private array $slotOpen = [];

    /** @var array<string, string> */
    private array $fragments = [];

    /** @var list<string> */
    private array $fragmentOpen = [];

    /** @var list<array{0: string, 1: int}|null> открытые @cache (null — не кэшируем) */
    private array $cacheOpen = [];

    /** @var array<string, string> */
    private array $located = [];

    /**
     * источник => [mtime, путь к скомпилированному файлу]. Статический: Renderer создаётся заново на каждый запрос
     * (у него своё состояние стеков и слотов), а компиляция шаблона должна происходить один раз на процесс воркера,
     * а не на каждый запрос.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private static array $compiledInMemory = [];

    /**
     * Скомпилированный PHP-код шаблонов из ОЗУ-кэша (CACHE_ENABLED + memory/redis): sha1(источника) => код.
     * Выполняется через eval: файла на диске нет, а демон отдаёт код всем процессам сразу.
     *
     * @var array<string, string>
     */
    private static array $ramCode = [];

    private const string RAM_SCHEME = 'neo-view-ram://';

    private const string RAM_PREFIX = 'view.compiled.';

    /** @var list<string> стек путей выполняемых шаблонов (для @once «по месту»). */
    private array $sources = [];

    private int $depth = 0;

    /** @var list<int|null> открытые узлы дерева дебагбара (директивы); пусто, пока APP_DEBUGBAR выключен */
    private array $nodeOpen = [];

    public function __construct(
        private ConfigTransfer $config,
        private Compiler $compiler,
    ) {
    }

    # ---------------------------------------------------------------- Публичное API

    public function render(
        string $view,
        array $data = [],
    ): string {
        return $this->depth === 0
            ? $this->renderTop($view, $data, true)
            : $this->evaluate($view, $data);
    }

    /**
     * Шаблон по абсолютному пути: путь заносится в таблицу найденных шаблонов под служебным именем,
     * дальше всё идёт обычным render() (компиляция, кэш, дебагбар).
     */
    public function renderFile(string $path, array $data = []): string
    {
        $real = realpath($path);

        if ($real === false || !is_file($real)) {
            throw new ViewException("Файл шаблона не найден: {$path}");
        }

        $name = 'file::' . $real;
        $this->located[$name] = $real;

        return $this->render($name, $data);
    }

    public function renderComponent(
        string $view,
        array $props = [],
        array $slots = []
    ): string {
        DebugBar::$on && DebugBar::viewKind('component');

        return $this->render($view, [
            'props' => (object) $props,
            'slots' => (object) $slots,
        ]);
    }

    /**
     * Отрендерить только @fragment('name') из шаблона.
     */
    public function renderFragment(string $view, string $fragment, array $data = []): string
    {
        $this->renderTop($view, $data, false, $captured);

        return $captured[$fragment]
            ?? throw new ViewException("Фрагмент «{$fragment}» не найден в шаблоне «{$view}».");
    }

    public function exists(string $view): bool
    {
        try {
            $this->locate($view);

            return true;
        } catch (ViewException) {
            return false;
        }
    }

    /**
     * Удалить скомпилированные PHP-файлы шаблонов.
     * Содержимое Cache (вывод шаблонов и @cache) сбрасывается средствами самого Cache.
     */
    public function flush(): void
    {
        self::$ramCode = [];
        self::$compiledInMemory = [];

        $ram = Ram::store();

        if ($ram instanceof PrefixFlushableContract) {
            $ram->flushPrefix(self::RAM_PREFIX);
        }

        $root = rtrim($this->config->cache->path, '/\\');
        foreach (glob("{$root}/compiled/*") ?: [] as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
    }

    # ---------------------------------------------------------------- Хелперы для скомпилированных шаблонов

    /** Экранирование для {{ }}. */
    public function e(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_array($value)) {
            throw new ViewException('Массив нельзя вывести через {{ }}: используйте @json или implode().');
        }

        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, $this->config->encoding);
    }

    /** Безопасный JSON для HTML (подходит и для атрибутов, и для <script>). */
    public function json(mixed $value): string
    {
        return json_encode(
            $value,
            JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        );
    }

    /** Живой экземпляр директивы (для csrf, session и т.п.). */
    public function directive(string $class): BasicDirective
    {
        return $this->compiler->directive($class);
    }

    /** @error: первое сообщение об ошибке поля или null. */
    public function error(array|object $errors, string $field): ?string
    {
        $value = is_array($errors) ? ($errors[$field] ?? null) : ($errors->{$field} ?? null);

        if (is_array($value)) {
            $value = reset($value);
        }

        return ($value === null || $value === false || $value === '') ? null : (string) $value;
    }

    /**
     * @include. Если перед ним были @slot — рендерит как компонент.
     */
    public function includeView(string $view, array $data = [], array $scope = []): string
    {
        if ($this->pendingSlots) {
            $slots = $this->pendingSlots;
            $this->pendingSlots = [];

            return $this->renderComponent($view, $data, $slots);
        }

        // Служебные переменные скомпилированного шаблона (__path, __items1 ...) наружу не отдаём.
        $scope = array_filter($scope, static fn($key) => !str_starts_with((string) $key, '__'), ARRAY_FILTER_USE_KEY);

        DebugBar::$on && DebugBar::viewKind('include');

        return $this->render($view, $data + $scope);
    }

    # @foreach / $loop

    public function loopPush(iterable $items): void
    {
        $parent = $this->loops ? end($this->loops) : null;
        $this->loops[] = new Loop($items, count($this->loops) + 1, $parent);
    }

    public function loopTick(): Loop
    {
        return end($this->loops)->advance();
    }

    public function loopPop(): void
    {
        array_pop($this->loops);
    }

    public function loopCurrent(): ?Loop
    {
        return $this->loops ? end($this->loops) : null;
    }

    # @push / @stack

    public function pushStart(string $name): void
    {
        $this->pushOpen[] = $name;
        $this->nodeOpen[] = DebugBar::$on ? DebugBar::directiveEnter('push', $name) : null;
        ob_start();
    }

    public function pushEnd(): void
    {
        DebugBar::$on && DebugBar::viewLeave(array_pop($this->nodeOpen));
        $name = array_pop($this->pushOpen);
        $this->stacks[$name][] = (string) ob_get_clean();
    }

    /** Возвращает метку; настоящий вывод подставляется после рендера всей страницы. */
    public function stack(string $name): string
    {
        return "\0neo-stack:{$name}\0";
    }

    # @extends / @section / @yield

    public function extendsView(string $view, array $data = []): void
    {
        $this->extendFrames[count($this->extendFrames) - 1] = [$view, $data];
    }

    public function sectionStart(string $name): void
    {
        $this->sectionOpen[] = $name;
        $this->nodeOpen[] = DebugBar::$on ? DebugBar::directiveEnter('section', $name) : null;
        ob_start();
    }

    public function sectionEnd(): void
    {
        DebugBar::$on && DebugBar::viewLeave(array_pop($this->nodeOpen));
        $name = array_pop($this->sectionOpen);
        $content = (string) ob_get_clean();
        $this->sections[$name] ??= $content;
    }

    public function yieldSection(string $name, string $default = ''): string
    {
        return $this->sections[$name] ?? $default;
    }

    # @slot

    public function slotStart(string $name): void
    {
        // Слоты, собранные ранее, прячем: @include внутри этого слота не должен их забрать.
        $this->slotOpen[] = [$name, $this->pendingSlots];
        $this->pendingSlots = [];
        $this->nodeOpen[] = DebugBar::$on ? DebugBar::directiveEnter('slot', $name) : null;
        ob_start();
    }

    public function slotEnd(): void
    {
        DebugBar::$on && DebugBar::viewLeave(array_pop($this->nodeOpen));
        [$name, $saved] = array_pop($this->slotOpen);
        $saved[$name] = (string) ob_get_clean();
        $this->pendingSlots = $saved;
    }

    # @once

    public function once(string $key, bool $local = false): bool
    {
        if ($local) {
            $key = end($this->sources) . $key;
        }

        if (isset($this->onceKeys[$key])) {
            return false;
        }

        return $this->onceKeys[$key] = true;
    }

    # @fragment

    public function fragmentStart(string $name): void
    {
        $this->fragmentOpen[] = $name;
        $this->nodeOpen[] = DebugBar::$on ? DebugBar::directiveEnter('fragment', $name) : null;
        ob_start();
    }

    public function fragmentEnd(): void
    {
        DebugBar::$on && DebugBar::viewLeave(array_pop($this->nodeOpen));
        $name = array_pop($this->fragmentOpen);
        $html = (string) ob_get_clean();
        $this->fragments[$name] = $html;
        echo $html;
    }

    # @cache

    /**
     * true — кусок найден в Cache и уже выведен (тело пропускается).
     * false — тело надо выполнить (и, если кэш активен, оно будет сохранено в cacheEnd).
     */
    public function cacheBegin(string $key, ?int $ttl = null): bool
    {
        $cache = $this->config->cache;

        $label = $key;

        if (!$cache->enabled || $cache->strategy !== 'directive') {
            $this->cacheOpen[] = null;
            $this->nodeOpen[] = DebugBar::$on ? DebugBar::directiveEnter('cache', $label) : null;

            return false;
        }

        $key = 'view.fragment.' . sha1($key);

        if (Cache::has($key)) {
            $this->cacheOpen[] = null;
            DebugBar::$on && DebugBar::directiveLeaf('cache', $label, 'hit');
            echo Cache::get($key);

            return true;
        }

        $this->cacheOpen[] = [$key, $ttl];
        $this->nodeOpen[] = DebugBar::$on ? DebugBar::directiveEnter('cache', $label) : null;
        ob_start();

        return false;
    }

    public function cacheEnd(): void
    {
        DebugBar::$on && DebugBar::viewLeave(array_pop($this->nodeOpen));
        $frame = array_pop($this->cacheOpen);
        if ($frame === null) {
            return;
        }

        $html = (string) ob_get_clean();
        Cache::put($frame[0], $html, $this->ttl($frame[1]));
        echo $html;
    }

    # ---------------------------------------------------------------- Внутренняя кухня

    /**
     * Рендер верхнего уровня: сбрасывает состояние, подставляет @stack, умеет кэш вывода.
     */
    private function renderTop(string $view, array $data, bool $useOutputCache, ?array &$captured = null): string
    {
        $this->loops = $this->pushOpen = $this->slotOpen = $this->fragmentOpen = $this->cacheOpen = [];
        $this->stacks = $this->onceKeys = $this->pendingSlots = $this->fragments = [];
        $this->sections = $this->sectionOpen = $this->extendFrames = $this->nodeOpen = [];

        $cache = $this->config->cache;
        $cacheKey = null;

        if ($useOutputCache && $cache->enabled && $cache->strategy === 'full') {
            $cacheKey = $this->outputKey($view, $data);
            if ($cacheKey !== null && Cache::has($cacheKey)) {
                return (string) Cache::get($cacheKey);
            }
        }

        $html = preg_replace_callback(
            '/\x00neo-stack:([^\x00]*)\x00/',
            fn(array $m) => implode('', $this->stacks[$m[1]] ?? []),
            $this->evaluate($view, $data)
        );

        $captured = $this->fragments;

        if ($cacheKey !== null) {
            Cache::put($cacheKey, $html, $this->ttl());
        }

        return $html;
    }

    private function evaluate(string $view, array $data, ?string $kind = null): string
    {
        $source = $this->locate($view);

        # Дерево View для дебагбара: узел на каждый выполняемый шаблон, с временем и временем компиляции.
        $node = null;

        if (DebugBar::$on) {
            $node = DebugBar::viewEnter($view, $source, $data, $kind);
            $compileStart = microtime(true);
        }

        try {
            [$compiled, $temporary] = $this->compileFile($source);
        } catch (Throwable $e) {
            DebugBar::$on && DebugBar::viewLeave($node);

            throw $e;
        }

        $node !== null && DebugBar::viewCompiled($node, (microtime(true) - $compileStart) * 1000);

        $level = ob_get_level();
        ob_start();
        $this->depth++;
        $this->sources[] = $source;
        $this->extendFrames[] = null;

        try {
            $this->run($compiled, $data);

            $output = (string) ob_get_clean();
            $parent = array_pop($this->extendFrames);

            # Дочерний шаблон: его собственный вывод отбрасываем, рендерим родителя.
            return $parent === null ? $output : $this->evaluate($parent[0], $parent[1] + $data, 'extends');
        } catch (Throwable $e) {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }

            if ($e instanceof ViewException) {
                throw $e;
            }

            $message = "Ошибка в шаблоне «{$view}» ({$source}): " . $e->getMessage();
            if ($this->config->debug) {
                $message .= " [скомпилированный файл: {$compiled}, строка {$e->getLine()}]";
            }

            throw new ViewException($message, 0, $e);
        } finally {
            $node !== null && DebugBar::viewLeave($node);
            array_pop($this->sources);
            $this->depth--;
            if ($temporary) {
                @unlink($compiled);
            }
        }
    }

    /** Изолированное выполнение скомпилированного файла. */
    private function run(string $__path, array $__data): void
    {
        extract($__data, EXTR_SKIP);

        if (str_starts_with($__path, self::RAM_SCHEME)) {
            eval('?>' . self::$ramCode[substr($__path, strlen(self::RAM_SCHEME))]);

            return;
        }

        include $__path;
    }

    /**
     * «mynamespace::components.card» или «pages.home» -> путь к файлу.
     * Точки превращаются в «/», так что выйти за пределы папки через «..» нельзя.
     */
    private function locate(string $view): string
    {
        if (isset($this->located[$view])) {
            return $this->located[$view];
        }

        if (!preg_match('~^(?:[A-Za-z][\w-]*::)?[\w\-./]+$~', $view)) {
            throw new ViewException("Недопустимое имя шаблона «{$view}».");
        }

        [$namespace, $name] = str_contains($view, '::') ? explode('::', $view, 2) : [null, $view];

        $root = $namespace === null
            ? $this->config->basicPath
            : ($this->config->namespaces[$namespace]
                ?? throw new ViewException("Пространство имён «{$namespace}» не зарегистрировано."));

        $base = rtrim($root, '/\\') . '/' . str_replace('.', '/', $name);

        foreach ($this->config->extensions as $extension) {
            if (is_file($base . $extension)) {
                return $this->located[$view] = $base . $extension;
            }
        }

        throw new ViewException(
            "Шаблон «{$view}» не найден: {$base}{" . implode(',', $this->config->extensions) . '}'
        );
    }

    /**
     * Возвращает [путь к PHP-файлу, временный ли он].
     */
    private function compileFile(string $source): array
    {
        $cache = $this->config->cache;

        # validate=false: шаблон уже компилировался в этом процессе, файловая система больше не нужна
        # (ни filemtime, ни is_file на каждый рендер).
        if (!$cache->validate && isset(self::$compiledInMemory[$source])) {
            return [self::$compiledInMemory[$source][1], false];
        }

        if (!$cache->enabled) {
            # Кэш выключен: шаблон всё равно компилируется один раз на процесс (и заново при изменении файла),
            # а не на каждый запрос с записью временного файла и пересборкой opcache.
            # Подпись файла: время изменения и размер одним stat. Одного mtime мало: две правки в одну секунду
            # дали бы одинаковую подпись, и в воркере остался бы старый скомпилированный шаблон.
            $stat = @stat($source);
            $mtime = $stat === false ? '0' : $stat['mtime'] . ':' . $stat['size'];
            $known = self::$compiledInMemory[$source] ?? null;

            if ($known !== null && $known[0] === $mtime && is_file($known[1])) {
                return [$known[1], false];
            }

            $path = sys_get_temp_dir() . '/neo-view-' . sha1($source . '|' . $mtime . '|' . getmypid()) . '.php';
            $this->writeAtomic($path, $this->compiler->compile($this->read($source)));

            if ($known !== null && $known[1] !== $path) {
                @unlink($known[1]);
            }

            self::$compiledInMemory[$source] = [$mtime, $path];

            return [$path, false];
        }

        $ram = Ram::store();

        if ($ram !== null) {
            return [$this->compileInRam($source, $ram), false];
        }

        $path = $this->cacheDir('compiled') . '/' . sha1($source) . '.php';

        $fresh = is_file($path)
            && filemtime($path) >= filemtime($source)
            && ($cache->lifetime === 0 || time() - filemtime($path) < $cache->lifetime);

        if (!$fresh) {
            $this->writeAtomic($path, $this->compiler->compile($this->read($source)));
        }

        self::$compiledInMemory[$source] = ['', $path];

        return [$path, false];
    }

    /**
     * Скомпилированный шаблон в ОЗУ-кэше (CACHE_ENABLED=true, стор memory или redis).
     * Подпись «время изменения:размер» проверяется одним stat, поэтому правка шаблона видна сразу.
     * Возвращает виртуальный путь, который понимает run().
     */
    private function compileInRam(string $source, CacheStoreContract $ram): string
    {
        $cache = $this->config->cache;
        $stat = @stat($source);
        $signature = $stat === false ? '0' : $stat['mtime'] . ':' . $stat['size'];
        $known = self::$compiledInMemory[$source] ?? null;

        if ($known !== null && $known[0] === $signature && str_starts_with($known[1], self::RAM_SCHEME)) {
            return $known[1];
        }

        $id = sha1($source);
        $key = self::RAM_PREFIX . $id;
        $entry = $ram->get($key);

        if (
            is_array($entry)
            && ($entry['signature'] ?? null) === $signature
            && is_string($entry['code'] ?? null)
            && ($cache->lifetime === 0 || time() - (int) ($entry['at'] ?? 0) < $cache->lifetime)
        ) {
            $code = $entry['code'];
        } else {
            $code = $this->compiler->compile($this->read($source));
            $ram->put($key, ['signature' => $signature, 'at' => time(), 'code' => $code], $cache->lifetime > 0 ? $cache->lifetime : null);
        }

        self::$ramCode[$id] = $code;
        self::$compiledInMemory[$source] = [$signature, self::RAM_SCHEME . $id];

        return self::RAM_SCHEME . $id;
    }

    private function read(string $file): string
    {
        $content = @file_get_contents($file);

        return $content === false
            ? throw new ViewException("Не удалось прочитать шаблон {$file}.")
            : $content;
    }

    private function outputKey(string $view, array $data): ?string
    {
        try {
            return 'view.output.' . sha1($view . '|' . serialize($data));
        } catch (Throwable) {
            return null; // в данных есть замыкание или ресурс — такой вывод не кэшируем
        }
    }

    private function cacheDir(string $sub): string
    {
        $dir = rtrim($this->config->cache->path, '/\\') . '/' . $sub;

        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new ViewException("Не удалось создать папку кэша {$dir}.");
        }

        return $dir;
    }

    /** TTL для Cache: null/0 в lifetime — бессрочно. */
    private function ttl(?int $ttl = null): ?int
    {
        $ttl ??= $this->config->cache->lifetime;

        return $ttl > 0 ? $ttl : null;
    }

    /** Запись через временный файл + rename: читатели не увидят недописанный кэш. */
    private function writeAtomic(string $path, string $content): void
    {
        $tmp = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';

        if (file_put_contents($tmp, $content, LOCK_EX) === false || !rename($tmp, $path)) {
            @unlink($tmp);
            throw new ViewException("Не удалось записать файл {$path}.");
        }

        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($path, true);
        }
    }
}
