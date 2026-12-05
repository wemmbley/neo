# Профилировщик

## API

```php
profiler();                 // Profiler (singleton), больше не дампит сам
profiler()->deep();         // переключить в режим xhprof, иначе ProfilerException
profiler()->isDeep();       // bool
profiler()->status();       // состояние расширения / режим / ошибка
profiler()->stats();        // статистика контейнера (DI)
profiler()->dump();         // прежнее поведение: dd() со статистикой
```

`deep()` бросает `ProfilerException` (коды `DISABLED`, `EXTENSION_MISSING`, `FUNCTION_MISSING`,
`START_FAILED`, `UNSUPPORTED_RUNTIME`) если профайлер выключен, расширение `xhprof`/`tideways_xhprof`
не найдено, в нём нет нужных функций, либо воркер Swoole обслуживает запросы конкурентно.

## Конфиг (`app/Config/Profiler.php`, `.env`)

| Ключ | Env | По умолчанию |
|---|---|---|
| `enabled` | `APP_PROFILER` | false |
| `deep` | `PROFILER_DEEP` = `off` / `armed` / `always` | `armed` |
| `keep`, `max_routes`, `sample`, `path`, `ignore` | — | 20 / 200 / 1.0 / `app/Storage/Profiler` / админские эндпоинты |

- `armed` — xhprof стартует только на роутах, «взведённых» из админки (N запросов).
- `always` — на каждом запросе (с учётом `sample`).
- Запуск xhprof происходит в `public/index.php` (`Standalone::boot`), чтобы захватить весь запрос.

## Где смотреть

- Страница исключения (debug) — вкладка «Профайлер».
- Админка → Аналитика → «Профилировщик» (только `root` и `admin`, только при `APP_PROFILER=true`).
