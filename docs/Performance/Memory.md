# Memory

Очень удобно хранить громоздкие SQL-результаты внутри которых множество 
JOIN'ов в огромные таблице в оперативной памяти. Это разительно снижает 
нагрузку на БД, позволяя работать с оперативкой а не с БД. Для этого 
в Neo реализован фасад `Memory::`, позволяющий работать с оперативной 
памятью. 

## Подключение Memory к Кэшу Neo.

Можно использовать `Memory::` напрямую, можно включить его по-умолчанию в кэш, 
и использовать через фасад `Cache::` таким образом:

```php 
Cache::put('myVar', 5); // кладёт в ОЗУ цифру 5 через демона.
Cache::get('myVar'); // получает значение myVar из ОЗУ через демона.
Cache::delete('myVar'); // удаляет из ОЗУ переменную myVar.
```

Для этого настройте `.env`:
```dotenv
CACHE_ENABLED=true
CACHE_STORE=memory
```

Такой подход автоматически даёт side-effect в виде переноса кэша Neo:

| Модуль | Изменения                                        |
|--------|--------------------------------------------------|
| View   | Кэширование скомпилированных Blade-файлов в ОЗУ. |
| Route  | Кэширование скомпилированных Route-путей в ОЗУ.  |
| Kernel | Кэширование всех зависимостей Container в ОЗУ.   |

## Механизм

Это работает через простой запуск `php cli serve:memory`, - эта команда 
запустит локальный PHP-процесс, который выступит хранилищем данных между 
всеми PHP-сессиями. В асинхронном подходе теряется необходимость в этом, 
ибо есть условный Swoole\Table, но в sync-mode вещь незаменимая.

Демон слушает один цикл событий, поэтому все операции над данными атомарны без 
блокировок: `Memory::increment()` и `Memory::add()` безопасны при любой конкурентности.

Таким образом каждый PHP-процесс сможет стучать в демона и работать 
с содержимым его стейта. 

Для примера:
```php 
Memory::put('myVar', 5); // кладёт в ОЗУ цифру 5 через демона.
Memory::get('myVar'); // получает значение myVar из ОЗУ через демона.
Memory::delete('myVar'); // удаляет из ОЗУ переменную myVar.
```

Каждую минуту (это можно настроить или отключить) демон ведёт запись в 
локальную файловую таблицу .sqlite для хранения своего состояния и 
логов происходящего. Это нужно для аварий, в случае падения сервера. 
Таким образом мы сохраним последнюю минуту жизни приложения. Так же 
по умолчанию обеспечивается чистка записей старее 7 дней, либо по CRON'у, 
либо через настройки демона в `app/Config/Cache.php`. Там же можно настроить 
транспортный адаптер.

## Транспортный адаптер

| Имя                 | Смысл                                                        |
|---------------------|--------------------------------------------------------------|
| UnixSocketTransport | Основной локальный транспорт Sync-FPM.                       |
| TcpTransport        | Удалённое подключение и распределённая инфраструктура.       |
| HttpTransport       | Опциональный административный API, мониторинг и диагностика. |

## Ускорение

Для более быстрой работы можно попробовать использовать Redis, для этого 
установите соответствующее расширение для PHP и измените `.env`:
```dotenv
CACHE_ENABLED=true
CACHE_STORE=redis
```

Все настройки Redis находятся в `app/Config/Cache.php` в секции `redis`.

## Движок: где лежат данные

| Движок  | Где хранит                                  | Когда                                             |
|---------|---------------------------------------------|---------------------------------------------------|
| `shm`   | Сегмент System V shared memory через FFI    | Linux/macOS (по умолчанию, если есть `ffi`).      |
| `array` | Массив PHP внутри процесса демона           | Windows и всё остальное, где нет shm.             |

`MEMORY_ENGINE=auto` выбирает `shm`, а если его нет, то `array`.

Что даёт `shm`, хотя в самом процессе PHP-массив быстрее:

- данные лежат вне кучи PHP, поэтому громоздкие результаты JOIN не упираются в `memory_limit` демона;
- сегмент переживает падение и перезапуск демона: новый демон подключается к тому же сегменту и сразу
  отдаёт данные, sqlite-снимок нужен только после перезагрузки сервера;
- объём ограничен размером сегмента: переполнение даёт `MemoryFullException`, а не падение процесса.

Каждый запрос к демону стоит ~45 мкс (сокет), поэтому на скорости клиента выбор движка не сказывается.
Размер сегмента: `MEMORY_SIZE` (по умолчанию 128 МБ). Чтобы изменить его у существующего сегмента, запустите
`php cli serve:memory --reset`. Сегмент удаляет `php cli memory:flush --destroy` (при остановленном демоне).

## API

```php
Memory::put('k', $value);            // скаляры, массивы, объекты
Memory::put('k', $value, 300);       // со сроком жизни (секунды, DateInterval или DateTimeInterface)
Memory::get('k', 'по умолчанию');    // значение, default или замыкание
Memory::has('k');
Memory::delete('a', 'b');            // вернёт сколько удалено
Memory::add('k', $value, 60);        // записать, только если ключа нет (атомарно)
Memory::increment('hits', 5);        // атомарно; Memory::decrement('hits')
Memory::many(['a', 'b']);            // один запрос вместо двух
Memory::putMany(['a' => 1, 'b' => 2], 60);
Memory::remember('report', 600, fn () => DB::heavyQuery());
Memory::pull('k');                   // прочитать и удалить
Memory::ttl('k');                    // секунды; -1 навсегда; null если ключа нет
Memory::expire('k', 120);
Memory::keys('user:');               // ключи по префиксу
Memory::flushPrefix('user:');        // удалить по префиксу; Memory::flush() всё
Memory::stats();                     // движок, заполнение, счётчики, снимки
```

Значения хранятся как байты, демон их не десериализует. Одно значение до `MEMORY_MAX_VALUE` (16 МБ).
Если демон недоступен, `Memory::` бросает `MemoryConnectionException`, а `Cache::` с сторами `memory` и
`redis` по умолчанию молчит (чтение — промах, запись — `false`): `fail_silently` в `app/Config/Cache.php`.

Консоль:

```bash
php cli serve:memory              # демон (--transport, --host, --port, --token, --http, --engine, --size, --no-snapshot, --reset)
php cli memory:status             # состояние
php cli memory:flush --prefix=view.  # очистка (--force без вопроса)
php cli memory:prune              # чистка по CRON
```

Демон в проде держите под supervisor/systemd. После остановки по SIGTERM/Ctrl+C он пишет последний снимок.

## Транспорты: настройка

Выбор: `MEMORY_TRANSPORT=auto|unix|tcp` (`auto`: unix, а в Windows tcp). Секция `memory.transports` в
`app/Config/Cache.php`.

- **unix**: сокет `app/Storage/Memory/memory.sock` (права 0600). Соединение постоянное, воркер FPM
  не платит за connect на каждый запрос. Если путь длиннее 100 байт, сокет создаётся в `sys_get_temp_dir()`.
- **tcp**: `MEMORY_TCP_HOST`, `MEMORY_TCP_PORT`, `MEMORY_TOKEN`. Вне loopback без токена демон не запустится.
- **http**: административный API, включается `MEMORY_HTTP=true` или `serve:memory --http`. Токен: заголовок
  `Authorization: Bearer ...` или `?token=`.

```bash
curl localhost:9511/health                          # без токена
curl -H 'Authorization: Bearer T' localhost:9511/stats
curl -H 'Authorization: Bearer T' 'localhost:9511/keys?prefix=neo:&limit=50'
curl -H 'Authorization: Bearer T' 'localhost:9511/entry?key=neo:view.output.1'
curl -H 'Authorization: Bearer T' localhost:9511/metrics      # Prometheus
curl -H 'Authorization: Bearer T' localhost:9511/log          # журнал демона
curl -X POST -H 'Authorization: Bearer T' localhost:9511/save  # так же /flush /prune /cleanup
```

## Снимки и очистка

Раз в `MEMORY_SNAPSHOT_INTERVAL` секунд (60; `0` отключает) демон записывает в `app/Storage/Memory/memory.sqlite`
только изменённые ключи (`memory_entries`) и накопленный журнал (`memory_log`). После падения сервера
демон поднимает состояние из файла. Если данные пережили падение в `shm`, файл не нужен.

Записи старше `retention_days` (7) чистятся:

- демоном каждые `cleanup.interval` секунд (3600; `0` отключает);
- или по CRON: `0 4 * * * php /путь/cli memory:prune`.

Журнал старше срока удаляется. Состояние старше срока удаляется, только если ключа уже нет в памяти;
живые ключи освежаются, поэтому бессрочные данные не пропадают. Если демон не запущен, `memory:prune`
работает с файлом напрямую.

## Что переносится в ОЗУ при `CACHE_ENABLED=true`

Для `CACHE_STORE=memory` и `CACHE_STORE=redis`:

- **View**: скомпилированный Blade-код хранится в кэше и выполняется из памяти (`eval`), файлов в
  `app/Storage/Cache/UI/Views/compiled` больше нет. Правка шаблона видна сразу (подпись `mtime:size`).
- **Route**: скомпилированные регулярки маршрутов лежат одним словарём (`ram.map.route.compiled`).
- **Kernel**: планы сборки зависимостей Container (`ram.map.kernel.plans`) с подписью файла класса.
  Классы, собранные до загрузки провайдеров, и классы с объектными значениями по умолчанию кэшу не попадают.

Словарь грузится одним запросом на процесс, новое пишется пачкой. Сбой кэша всегда превращается в обычный
расчёт. `Renderer::flush()` и `php cli memory:flush --prefix=neo:view.compiled.` сбрасывают шаблоны.

## Redis

```dotenv
CACHE_ENABLED=true
CACHE_STORE=redis
REDIS_HOST=127.0.0.1
REDIS_PORT=6379
REDIS_PASSWORD=
REDIS_DB=0
```

Остальное в `app/Config/Cache.php`, секция `redis`: `path` (unix-сокет), `scheme` (`tls`), `username`, `timeout`,
`read_timeout`, `persistent`, `fail_silently`. Нужны `ext-redis` и Redis 6.0+ (`KEEPTTL`). Формат значений тот же,
что у демона. `increment` атомарен (Lua), числа в нём точны до 2^53.
`Cache::flush()` удаляет только ключи с префиксом `neo:` (при пустом префиксе делает `FLUSHDB`).

## Тесты

`php cli test` запускает `neo/Information/Memory/Tests` (раскомментируйте путь в `app/Config/Console.php`):
кодек и протокол, оба движка (включая падение посреди записи shm), обработчик команд, снимки, демон в отдельном
процессе по unix/tcp/http, восстановление после `kill -9`, `MemoryStore`, ОЗУ-кэш Route и Kernel.
