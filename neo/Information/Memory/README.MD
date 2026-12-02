# Neo Memory

Общая память между PHP-процессами: фасад `Memory::`, стор `Cache::` (`CACHE_STORE=memory`) и ОЗУ-кэш View/Route/Kernel.

- Демон: `php cli serve:memory` (движок shm через FFI или array; транспорты unix / tcp / http-admin).
- Снимки в sqlite раз в минуту, чистка записей старше 7 дней (`memory:prune` для CRON).
- Redis: `CACHE_STORE=redis`, настройки в `app/Config/Cache.php`.
- Полное описание: `docs/Performance/Memory.md`.
- Тесты: `neo/Information/Memory/Tests`.
- Структуры: хеши, множества, sorted set и подсчёты внутри демона (`Memory::hincrby`, `zincrby`, `sinter`, `aggregate`…).
- Распределённо: `MEMORY_NODES`, TLS, самостоятельный запуск `bin/memoryd.php` как отдельного сервиса.
