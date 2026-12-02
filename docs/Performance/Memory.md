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

## Скорость: чтение мимо демона

Круг по сокету стоит ~50 мкс (у Redis через PHP-клиент примерно столько же: время уходит на системные вызовы и
переключение процессов, а не на хеш-таблицу). Поэтому чтение сделано без сокета: процесс PHP подключается к сегменту
shm **только на чтение** и ищет ключ сам, без блокировок (seqlock: `seq` и `dirty` в заголовке; запись демона, застигнутая
посреди чтения, обнаруживается, и чтение повторяется или уходит в сокет). Писатель по-прежнему один, демон.

| Операция (shm, 200 байт)            | Скорость       | Круг       |
|-------------------------------------|----------------|------------|
| `get` / `has` / `many` (прямое)     | ~700–800k/с    | ~1,2 мкс   |
| `get` через сокет (`direct_read=false`) | ~20k/с     | ~50 мкс    |
| `put` по одному                     | ~19k/с         | ~50 мкс    |
| `pipeline()`                        | ~120–200k/с    |            |
| `putMany()` (один MSET)             | ~300k/с        |            |

Условия прямого чтения: демон на этой же машине (unix-сокет или loopback tcp без токена), движок `shm`, `ffi.enable=true`
(в FPM по умолчанию `preload`, тогда клиент молча ходит в сокет), `direct_read` включён (`auto`: только x86/x64, на ARM
lock-free чтение требует барьеров памяти, которых у PHP нет). Читатель доверяет сегменту, пока демон шлёт heartbeat
(раз в секунду, протухает через 3 с): после остановки демона чтение в течение ~1 с ещё может отдавать данные,
дальше клиент идёт в сокет и получает честную `MemoryConnectionException`. Просроченные ключи читатель видит как
отсутствующие, удаляет их демон.

Запись по одной упирается в круг по сокету, поэтому пачки пишите так:

```php
Memory::pipeline(function (Pipeline $p) {
    $p->put('a', 1, 60)->put('b', [1, 2])->increment('hits')->delete('old');
});                                   // → [true, true, 5, 1]: одним кругом, результаты по порядку
Memory::putMany([...], 60);           // однородные записи одним MSET
```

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

## Хеши, множества, sorted set и подсчёты в демоне

Кроме строк демон хранит структуры. Всё считается внутри демона, атомарно (цикл событий однопоточный):
не нужно читать данные, менять в PHP и писать обратно.

```php
// Хеш: поля любых типов
Memory::hset('user:7', ['name' => 'Иван', 'visits' => 0]);
Memory::hincrby('user:7', 'visits');            // 1, атомарно; hincrby('..', 'balance', 2.5) для дробей
Memory::hgetall('user:7'); Memory::hget('user:7', 'name'); Memory::hmget('user:7', ['name', 'visits']);
Memory::hdel('user:7', 'name'); Memory::hlen('user:7'); Memory::hexists('user:7', 'visits');

// Множество
Memory::sadd('online', 'ann', 'bob'); Memory::srem('online', 'bob'); Memory::smembers('online');
Memory::sinter('online', 'admins'); Memory::sunion(...); Memory::sdiff(...);
Memory::sinterstore('both', 'online', 'admins');  // + sunionstore, sdiffstore
Memory::spop('queue', 3); Memory::srandmember('online'); Memory::sismember('online', 'ann'); Memory::scard('online');

// Sorted set: рейтинги, ленты, очереди по времени
Memory::zadd('top', ['ann' => 150, 'bob' => 90]);
Memory::zincrby('top', 'bob', 70);                 // 160.0
Memory::zrevrange('top', 0, 9, true);              // топ-10: ['bob' => 160.0, 'ann' => 150.0]
Memory::zrank('top', 'ann'); Memory::zrevrank('top', 'ann');
Memory::zrangebyscore('top', '(100', '+inf', true, 0, 20);   // по счёту: «(» исключает границу
Memory::zcount('top', 100, 200); Memory::zscore('top', 'ann');
Memory::zpopmin('queue', 5); Memory::zpopmax('top');  // достать и удалить
Memory::zremrangebyscore('events', '-inf', time() - 3600);   // выбросить старое
Memory::zunionstore('week', ['mon' => 1, 'tue' => 1]);       // с весами; zinterstore: пересечение

// Подсчёты внутри демона без выгрузки данных
Memory::aggregate('top', 'sum');                   // count | sum | min | max | avg
Memory::aggregate('user:7', 'sum');                // по числовым значениям хеша
Memory::type('top');                               // string | hash | set | zset | none
```

Срок жизни, удаление и поиск те же, что у строк: `Memory::expire('online', 60)`, `ttl`, `delete`, `keys`, `flushPrefix`, `flush`,
`Memory::pipeline(...)` (там есть `hset`, `hincrby`, `sadd`, `zadd`, `zincrby`, `zrem`). Структура и строка не могут делить
один ключ: попытка вернёт ошибку `WRONGTYPE`. Пустая структура исчезает сама. Баллы sorted set: числа, `+inf`/`-inf`;
элементы сравниваются побайтово. Ранги и диапазоны не пересортировывают набор (вставка по бинарному поиску).

Особенности: структуры живут в куче процесса демона, а не в shm. Поэтому (1) прямого чтения из shm для них нет, всё через сокет;
(2) от падения демона их спасает sqlite-снимок (раз в минуту, целиком по изменённым структурам), а не shm; (3) всего в них
не больше `memory.structures.max_items` элементов (5 млн), а память ограничивает `memory_limit` демона.

## Распределённая работа: демон как отдельный сервис (как Redis)

Демон можно вынести с веб-сервера на отдельные машины. Клиент делит ключи между узлами консистентным хешированием
(при добавлении узла уходит ~1/N ключей, для кэша это просто промах).

**1. Запуск демона на сервере** без фреймворка (нужна папка `neo/`, PHP 8.3+, pcntl; для shm ещё ffi):

```bash
php neo/Information/Memory/bin/memoryd.php --host=0.0.0.0 --port=9510 --token=СЕКРЕТ \
    --tls-cert=/etc/memoryd/cert.pem --tls-key=/etc/memoryd/key.pem --data=/var/lib/memoryd
```

Параметры: `--engine`, `--size`, `--no-snapshot`, `--retention-days`, `--http-port` (админ API), `--tls-ca`, `--tls-client-auth`
(только клиенты с сертификатом этого CA), `--config=memory.json`. Все они же через `MEMORYD_*`. Вне loopback токен обязателен
(без него демон не стартует). Под systemd: `ExecStart=/usr/bin/php .../memoryd.php ...`, `Restart=always`.
Либо обычный `php cli serve:memory --transport=tcp --host=0.0.0.0 --token=...` из проекта.

**2. Клиенты** (`.env` веб-серверов):

```dotenv
CACHE_ENABLED=true
CACHE_STORE=memory
MEMORY_TRANSPORT=tcp
MEMORY_TCP_HOST=10.0.0.5          # один удалённый демон
MEMORY_TOKEN=СЕКРЕТ
MEMORY_TLS=true
MEMORY_TLS_CA=/etc/memoryd/ca.pem
MEMORY_TLS_PEER_NAME=memory.internal

# или кластер из нескольких узлов (токен и TLS общие из transports.tcp)
MEMORY_NODES=10.0.0.5:9510,10.0.0.6:9510,10.0.0.7:9510
```

Для узлов с разными настройками задайте в `app/Config/Cache.php` `memory.nodes` массивом:
`[['host' => '10.0.0.5', 'port' => 9510, 'weight' => 2, 'token' => '..'], ['transport' => 'unix', 'path' => '...']]`.

**Как это работает**

- Ключ → узел: консистентное кольцо (128 точек на вес узла). Операции над несколькими ключами (`many`, `putMany`, `delete`,
  `pipeline`) группируются по узлам, ответы собираются в исходном порядке. `keys`, `flush`, `flushPrefix`, `prune`, `stats`,
  `ping` обходят все узлы (`stats()` возвращает `['cluster' => true, 'nodes' => [...]]`).
- Теги: всё внутри фигурных скобок определяет узел: `{user:7}:profile`, `{user:7}:cart` лежат вместе. Операции над несколькими
  ключами (`sinter`, `sunionstore`, `zunionstore`...) требуют одного узла: ключи на разных узлах дают `MemoryException`
  с подсказкой про тег, а не молчаливо неверный результат.
- Упавший узел: операции над его ключами бросают `MemoryConnectionException` (`Cache::` с `fail_silently` превращает это в промах),
  остальные ключи работают. Репликации и автоматического переезда ключей нет: узел это кэш/рабочая память. Вернулся узел
  (с shm или снимком из sqlite) — вернулись и его данные.
- Прямое чтение из shm работает только для одного локального демона; в кластере и для удалённого узла всё идёт по сокету.
- TLS: `tls://`, сертификат демона (`cert`/`key`), проверка клиентом (`cafile`, `peer_name`, `verify`), по желанию взаимная
  (`require_client_cert`). Рукопожатие делается синхронно внутри цикла демона (до 1 с на новое соединение), поэтому держите
  соединения постоянными (клиент так и делает) и закрывайте порт файрволом от посторонних. Для высоконагруженной сети
  альтернатива: демон на loopback и туннель WireGuard/stunnel.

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
