# Neo: спецификация Media

Nov 30, 2026

## Обзор

Neo Media — универсальный способ прикреплять файлы к моделям ORM: загрузка с проверкой, хранение на любом диске Storage, коллекции с правилами, производные картинки (конверсии), удаление вместе с владельцем. Это аналог `spatie/laravel-medialibrary`: API намеренно похож (`addMedia()->toMediaCollection()`, `getFirstMediaUrl()`, `registerMediaConversions()`), отличия описаны в разделе «Отличия от Spatie».

| Часть | Пространство имён | Что внутри |
| --- | --- | --- |
| Модуль | `Neo\Information\Media` | `MediaServiceProvider`, `MediaManager`, `config.php` |
| Модель | `…\Media\Models` | `Media` (таблица `media`) |
| Подключение к модели | `…\Media\Concerns`, `…\Media\Contracts` | трейт `InteractsWithMedia`, интерфейсы `HasMedia`, `PathGenerator`, `ImageGenerator` |
| Загрузка | `…\Media\Support` | `FileAdder`, `FileName`, `MimeTypes`, `DefaultPathGenerator`, `UuidPathGenerator`, `GdImageGenerator`, `CascadeDelete`, `MediaTable` |
| Коллекции и конверсии | `…\Media\Collections`, `…\Media\Conversions` | `MediaCollection`, `Conversion`, `ConversionRunner` |
| Фон | `…\Media\Tasks` | `PerformConversionsTask` |
| События, ошибки | `…\Media\Events`, `…\Media\Exceptions` | `MediaAdded`, `MediaDeleted`, `ConversionCompleted`, `ConversionFailed`; `MediaException` и наследники |
| Консоль | `…\Media\Console` | `media:regenerate`, `media:clean`, `media:clear` |

Зависимости от остального Neo: Storage (`StorageManager`, `Disk`, `Image`, `UploadedFile`), Database и ORM (`Model`, морф-связь), `Dispatcher` событий, `TaskDispatcher` (необязательно, для фоновых конверсий), консольные команды.

Принципы:

- Файл принадлежит одной модели (`model_type` + `model_id`), как в Spatie. Общие файлы, которыми делятся несколько моделей, в модуль не входят (см. «Что не входит»).
- Файловая система и БД не транзакционны вместе, поэтому порядок такой: сначала запись в БД (нужен `id` для пути), потом файл; если файл не записался, запись удаляется.
- Ничему от клиента не доверяем: тип определяется по содержимому, расширение выбирается по типу, имя очищается.
- Модуль не хранит состояния запроса: безопасен между корутинами Swoole.

## Подключение

1. Провайдер в `app.providers` **после** `StorageServiceProvider`, `DatabaseServiceProvider`, `EventServiceProvider` и `ORMServiceProvider`:

   ```php
   \Neo\Information\Media\MediaServiceProvider::class,
   ```

2. Настройки в `app/Config/Media.php` (достаточно ключей, которые меняете; остальное берётся из `neo/Information/Media/config.php`). Ключи верхнего уровня заменяются целиком, вложенные массивы (`denied_mime_types`) копируйте полностью.
3. Таблица: `php cli migrate` (миграция модуля подключается провайдером, копировать её в приложение не нужно).
4. Диск: любой диск из `app/Config/Storage.php`. Для картинок на странице нужен диск с URL, то есть `public` или любой с `serve => true`. Закрытые файлы кладите на `local` и отдавайте через `$media->toResponse()` или `download()`.

Провайдер делает три вещи: регистрирует `MediaManager` (синглтон), добавляет команды, подписывается на `orm.deleted: *`, чтобы удалять файлы вместе с моделью.

## Конфигурация

| Ключ | Что задаёт | По умолчанию |
| --- | --- | --- |
| `disk` | диск оригиналов | `env('MEDIA_DISK', 'public')` |
| `conversions_disk` | диск конверсий; `null` = тот же, что у оригинала | `null` |
| `model` | класс модели; наследник `Media` | `Media::class` |
| `max_file_size` | лимит размера, байт; `null` = без лимита | 10 МиБ |
| `path_generator` | класс генератора путей | `DefaultPathGenerator` |
| `path_prefix` | префикс путей на диске (`media/`) | `''` |
| `image_generators` | генераторы растровой основы для конверсий | `[GdImageGenerator::class]` |
| `image_limits` | `max_width`, `max_height` исходной картинки, пиксели | 10000 x 10000 |
| `queue_conversions` | конверсии по умолчанию идут в фон | `false` |
| `version_urls` | добавлять `?v=<updated_at>` к URL | `false` |
| `denied_mime_types` | запрещённые типы по содержимому | html, svg, js, php, sh, exe и др. |
| `denied_extensions` | запрещённые расширения для файлов неизвестного типа | php*, phar, sh, exe, js, html, svg, ini и др. |
| `fallback_url` | запасной URL, если файла нет | `null` |

Диск и диск конверсий сохраняются **в записи** (`media.disk`, `media.conversions_disk`). Смена конфига не ломает ранее загруженные файлы: они продолжают читаться со своих дисков.

## Схема БД

Одна таблица `media`. Колонки описаны в `Support\MediaTable`, миграция модуля декларативная.

| Колонка | Тип | Смысл |
| --- | --- | --- |
| `id` | bigint, PK | идентификатор; по умолчанию входит в путь на диске |
| `model_type`, `model_id` | string(255), bigint | владелец (морф-связь, в `model_type` лежит FQCN класса); индекс по `(model_type, model_id, collection_name)` |
| `uuid` | string(36), unique | публичный идентификатор (в URL используйте его, а не `id`, если нельзя раскрывать нумерацию) |
| `collection_name` | string(128) | коллекция, по умолчанию `default` |
| `name` | string(255) | имя для показа, без расширения, можно менять |
| `file_name` | string(255) | имя файла на диске; менять нельзя: от него зависят пути |
| `mime_type` | string(127), null | тип по содержимому |
| `disk`, `conversions_disk` | string(64) | диски оригинала и конверсий (`conversions_disk` null = как `disk`) |
| `size` | bigint | размер, байт |
| `hash` | string(64), null, индекс | sha256 содержимого оригинала (для поиска дублей) |
| `width`, `height` | int, null | размеры картинки |
| `custom_properties` | json, null | произвольные свойства (`alt`, `title`, любые ваши) |
| `generated_conversions` | json, null | `{"thumb": "photo-thumb.webp", "wide": false}`: имя готового файла или `false`, если не получилось |
| `order_column` | int, null | порядок внутри модели и коллекции |
| `created_at`, `updated_at` | timestamps | |

## Подключение к модели

```php
use Neo\Information\Media\Concerns\InteractsWithMedia;
use Neo\Information\Media\Contracts\HasMedia;
use Neo\Information\Media\Models\Media;

final class Post extends Model implements HasMedia
{
    use InteractsWithMedia;

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('cover')
            ->singleFile()
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp'])
            ->useFallbackUrl('/img/no-cover.png');

        $this->addMediaCollection('gallery')->onlyKeepLatest(20);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumb')->cover(300, 200)->format('webp')->quality(80);
        $this->addMediaConversion('hero')->width(1600)->performOnCollections('cover')->queued();
    }
}
```

`HasMedia` и трейт обязательны оба: интерфейс нужен, чтобы модуль не трогал чужие модели (по нему проверяется `model_type`, он же включает удаление файлов вместе с моделью).

Трейт добавляет приватные свойства для кеша. Они приватные намеренно: ORM видит только публичные, иначе они попали бы в «динамические атрибуты» и в запрос `INSERT`.

### Массовая загрузка (eager loading)

Без дополнительных действий `getMedia()` делает один запрос на экземпляр модели и кеширует результат. Чтобы грузить файлы списка моделей одним запросом, объявите отношение атрибутом и используйте `with('media')`:

```php
#[MorphMany(Media::class, 'model', name: 'media')]
final class Post extends Model implements HasMedia { ... }

Post::query()->with('media')->get();   // getMedia() дальше запросов не делает
```

Метод `media()` из трейта возвращает ту же связь для запросов вида `$post->media()->where(...)->get()`.

## Загрузка файлов

`$model->addMedia($source)` возвращает `FileAdder`; запись и файл создаёт `toMediaCollection($collection = 'default', ?string $disk = null)`.

| Источник | Метод |
| --- | --- |
| Загруженный файл (`UploadedFile`), путь на сервере или `SplFileInfo` | `addMedia($file)` |
| Файл из запроса | `addMediaFromRequest($request, 'key')` |
| Строка с содержимым | `addMediaFromString($bytes, 'name.png')` |
| Поток | `addMediaFromStream($stream, 'name.png')` |
| base64 (в том числе `data:image/png;base64,...`) | `addMediaFromBase64($base64, 'name')` |

Строка в `addMedia()` это **путь на сервере**, а не пользовательский ввод. Данные от пользователя передавайте только объектом `UploadedFile`.

Настройка цепочки (все методы необязательны):

| Метод | Действие |
| --- | --- |
| `usingName(string)` | имя для показа |
| `usingFileName(string)` | желаемое имя файла (будет очищено, расширение подберётся по содержимому) |
| `withCustomProperties(array)` | `custom_properties` |
| `setOrder(int)` | порядок (по умолчанию в конец коллекции) |
| `storingConversionsOnDisk(string)` | диск конверсий для этого файла |
| `sanitizingFileName(Closure)` | своя предобработка имени; результат всё равно проходит `FileName` |
| `withoutConversions()` | не строить конверсии сейчас (потом `media:regenerate`) |
| `deletingOriginal()` | удалить исходный файл после сохранения |
| `preservingOriginal()` | оставить исходный (поведение по умолчанию; метод для совместимости со Spatie) |

Порядок `toMediaCollection()`:

1. Модель должна быть сохранена (`exists`), иначе `MediaException`.
2. Проверки: размер (`max_file_size`, затем лимит коллекции), тип по содержимому (`denied_mime_types`), правила коллекции (`acceptsMimeTypes`, `acceptsFile`). Любая проверка выбрасывает исключение **до** записи чего-либо.
3. Имя файла (см. «Безопасность»), диск (аргумент → диск коллекции → `media.disk`).
4. Запись в БД, затем запись файла на диск. Сбой записи: запись удаляется, исключение пробрасывается.
5. `MediaAdded`, лимиты коллекции (`singleFile`, `onlyKeepLatest`), конверсии.

Временные файлы, которые создали строка, поток и base64, удаляются всегда, в том числе при ошибке.

## Коллекции

`addMediaCollection($name)` возвращает `MediaCollection`. Файл можно добавить и в необъявленную коллекцию: тогда действуют общие правила модуля. Имя коллекции: латиница, цифры, `_`, `-`, `.`, до 128 символов.

| Метод | Действие |
| --- | --- |
| `singleFile()` | хранит один файл, новый заменяет прежний (старый удаляется вместе с файлами) |
| `onlyKeepLatest(int $n)` | оставляет $n последних |
| `acceptsMimeTypes(array)` | разрешённые типы по содержимому; поддерживается `image/*` |
| `acceptsFile(Closure)` | своя проверка: `fn (string $path, string $mime, int $size): bool` |
| `maxFileSize(int)` | лимит коллекции (жёстче глобального не обходит) |
| `useDisk(string)`, `storeConversionsOnDisk(string)` | диски коллекции |
| `useFallbackUrl(string, string $conversion = '')`, `useFallbackPath(...)` | что вернуть, когда файла нет |
| `registerMediaConversions(Closure)` | конверсии только для этой коллекции |

## Чтение

| Метод модели | Возвращает |
| --- | --- |
| `getMedia($collection = 'default', array\|Closure $filters = [])` | коллекция `Media` по порядку (`order_column`, затем `id`). Массив фильтров сверяет `custom_properties`, Closure получает `Media` |
| `getFirstMedia()`, `getLastMedia()` | `Media` или `null` |
| `hasMedia()` | `bool` |
| `getFirstMediaUrl($collection, $conversion = '')` | URL; нет файла: запасной URL коллекции, затем `media.fallback_url`, затем `''` |
| `getFirstMediaPath()` | локальный путь или запасной путь |
| `media()` | отношение для своих запросов |
| `flushMediaCache()` | сбросить кеш экземпляра |

Методы `Media`:

| Группа | Методы |
| --- | --- |
| URL и пути | `getUrl($conversion = '')`, `getAvailableUrl(['webp', 'thumb'])`, `getPath()` (только локальные диски), `getTemporaryUrl($expiration, $conversion = '', $options = [])`, `getDiskPath()`, `getDirectory()`, `getConversionsDirectory()` |
| Содержимое | `contents()`, `stream()`, `toResponse()` (inline только для безопасных типов), `download($name = null)` |
| Описание | `extension()`, `type()` (`image`, `video`, `audio`, `pdf`, `document`, `archive`, `text`, `other`), `isImage()`, `humanReadableSize()` |
| Свойства | `getCustomProperty('seo.title', $default)`, `hasCustomProperty()`, `setCustomProperty()`, `forgetCustomProperty()` (точечная нотация; после `set` и `forget` вызовите `save()`) |
| Конверсии | `hasGeneratedConversion($name)`, `getGeneratedConversions()` (`имя => bool`) |
| Владелец | `model()` (один запрос, затем кеш; `null`, если владельца нет или класс недопустим) |
| Операции | `copy($model, $collection, $disk, $fileName)`, `move(...)`, `Media::setNewOrder([3, 1, 2])` |

Все `$conversion` работают одинаково: пока конверсия не готова (в очереди, не получилась) или имя не существует, возвращается оригинал. Опечатка в имени конверсии исключения не бросает.

`getUrl()` требует диск с URL (`serve => true`). Для закрытых дисков используйте `toResponse()`/`download()` в контроллере с проверкой прав или `getTemporaryUrl()`.

## Конверсии

`addMediaConversion($name)` возвращает `Conversion`. Имя: латиница, цифры, `_`, `-`, до 64 символов. Операции выполняются в порядке объявления; до них картинка поворачивается по EXIF (`withoutOrientation()` отключает).

| Метод | Действие |
| --- | --- |
| `resize(?w, ?h)`, `width(w)`, `height(h)`, `fit(w, h)` | вписать в рамку с сохранением пропорций |
| `cover(w, h)` | заполнить рамку с обрезкой по центру |
| `crop(w, h, x, y)` | вырезать область |
| `manipulate(Closure)` | своя операция над `Storage\Domain\Image` |
| `format('jpg'\|'png'\|'webp')`, `quality(1..100)` | формат и качество результата; без `format()` формат исходный |
| `performOnCollections(...$names)` | только для этих коллекций |
| `queued()` / `nonQueued()` | в фон или сразу независимо от `queue_conversions` |

Файл конверсии: `{каталог конверсий}/{имя без расширения}-{конверсия}.{расширение результата}`, например `42/conversions/photo-thumb.webp`. Имя готового файла хранится в `generated_conversions`, поэтому смена формата конверсии не ломает старые записи.

Выполнение (`ConversionRunner`):

1. Конверсии берутся у модели-владельца: `registerMediaConversions($media)` плюс конверсии коллекции, отфильтрованные по `performOnCollections`.
2. Для каждого mime подбирается `ImageGenerator`; нет подходящего (например, PDF): конверсии пропускаются без ошибки.
3. Исходная картинка проверяется на `image_limits`, для каждой конверсии декодируется заново (операции не накапливаются).
4. Сбой одной конверсии пишет `false` в `generated_conversions`, отправляет `ConversionFailed` и не мешает остальным и исходному файлу.
5. При пересоздании со сменой формата прежний файл конверсии удаляется.

### Фоновое выполнение

Конверсия идёт в фон, если она `queued()` либо (не `nonQueued()` и `queue_conversions = true`) и в контейнере есть `TaskDispatcher`. Без него выполняется сразу. Задача `PerformConversionsTask` получает `media_id` и список имён, заново находит запись и конверсии; если записи уже нет, завершается молча. Пока задача не выполнена, `getUrl('thumb')` отдаёт оригинал.

Сейчас в Neo нет надёжной очереди: `TaskDispatcher` это фоновые задачи Swoole внутри процесса, и невыполненные при остановке сервера задачи теряются. Если важна гарантия, оставляйте `queue_conversions = false` либо периодически запускайте `php cli media:regenerate --only-missing`.

### Свои генераторы

Встроенный `GdImageGenerator` понимает JPEG, PNG, GIF, WEBP. Для превью PDF или видео реализуйте `Contracts\ImageGenerator` (`supports($mime)`, `generate($binary, $mime): string` с байтами растра) и добавьте класс в `media.image_generators`.

## Пути на диске

`PathGenerator` отвечает на два вопроса: каталог оригинала и каталог конверсий (относительные пути с `/` на конце). Требования: путь уникален для записи и не зависит от изменяемых полей.

| Генератор | Пути |
| --- | --- |
| `DefaultPathGenerator` | `{prefix}{id}/` и `{prefix}{id}/conversions/` |
| `UuidPathGenerator` | `{prefix}ab/cd/{uuid}/` и `.../conversions/`: нельзя перебрать по возрастанию `id`; рекомендуется для публичных дисков |

Свой генератор указывается в `media.path_generator`. Менять генератор при уже загруженных файлах нельзя без переноса файлов: пути считаются «на лету», а не хранятся.

## Удаление

- `$media->delete()` удаляет запись, оригинал и файлы конверсий, затем пустые каталоги, и отправляет `MediaDeleted`. Если часть файлов удалить не удалось, `filesDeleted = false`, остатки уберёт `media:clean`.
- Общий каталог (корень диска) не удаляется никогда; каталог удаляется, только когда стал пустым.
- Модель удалена насовсем (`delete()` без мягкого удаления или `forceDelete()`): файлы удаляются вместе с ней. Мягкое удаление файлы не трогает. Переопределите `shouldDeletePreservingMedia(): bool`, чтобы сохранять файлы.
- Методы модели: `deleteMedia($idOrMedia)` (чужой файл не удаляет, вернёт `false`), `clearMediaCollection()`, `clearMediaCollectionExcept()`, `deleteAllMedia()`.
- Массовое удаление запросом (`Media::query()->delete()`, `Post::query()->delete()`) обходит события ORM, файлы остаются. После него запустите `php cli media:clean`.

## Безопасность

| Угроза | Защита |
| --- | --- |
| Подмена типа расширением или заголовком (`shell.php` с картинкой, `Content-Type: image/png` у HTML) | тип определяется по содержимому (`finfo`); для известных типов расширение выбирается по типу, имя клиента ему не указ |
| Исполнение кода через двойное расширение (`evil.php.jpg`) | точки внутри имени заменяются на `-` |
| Обход каталога (`../../x`) | из имени берётся только `basename`; допускаются буквы любого алфавита, цифры, `_`, `-`; пути строятся генератором, а не клиентом |
| XSS через HTML и SVG, отдаваемые с вашего домена | `text/html`, `image/svg+xml` и подобные запрещены по умолчанию (`denied_mime_types`). Разрешаете SVG осознанно: уберите его из списка и отдавайте через `toResponse()` или с отдельного домена |
| Неизвестный тип с опасным расширением | расширение из `denied_extensions` приводит к `FileTypeNotAllowed` |
| Подмена `model_type` в БД | `Media::model()` создаёт только настоящие классы `Model`, реализующие `HasMedia` |
| Большие файлы и «бомбы» | `max_file_size` проверяется до записи; `image_limits` перед декодированием |
| Перебор файлов по возрастающему `id` | `UuidPathGenerator`; закрытые файлы отдавайте через контроллер |
| Удаление чужих файлов | `deleteMedia()` работает только в рамках файлов этой модели |

Ответственность приложения: проверять права на скачивание закрытых файлов, не передавать пользовательский ввод строкой в `addMedia()`, валидировать `custom_properties`, пришедшие от клиента.

## События

Диспетчер событий Neo получает объекты:

| Событие | Когда |
| --- | --- |
| `MediaAdded($media)` | файл сохранён (конверсии могут быть ещё в фоне) |
| `MediaDeleted($media, $filesDeleted)` | запись удалена |
| `ConversionCompleted($media, $conversion, $fileName)` | конверсия готова |
| `ConversionFailed($media, $conversion, $error)` | конверсия не получилась |

## Консоль

| Команда | Что делает |
| --- | --- |
| `media:regenerate [--model=] [--collection=] [--conversion=a,b] [--ids=1,2] [--only-missing]` | пересоздаёт конверсии (после смены их описания); код возврата 1, если часть не получилась |
| `media:clean [--dry-run] [--force]` | удаляет записи без владельца и каталоги-сироты на диске (только с `DefaultPathGenerator`); записи без файла только перечисляет |
| `media:clear {model} {collection?} [--force]` | удаляет все файлы модели или коллекции |

## Исключения

Все наследуют `MediaException`: `FileDoesNotExist`, `FileIsTooBig`, `FileTypeNotAllowed`, `CollectionRejectedFile`, `InvalidConversion` (ошибка в описании конверсии).

## Отличия от Spatie

| Тема | Spatie | Neo |
| --- | --- | --- |
| Исходный файл после `toMediaCollection()` | удаляется, `preservingOriginal()` оставляет | **остаётся**, `deletingOriginal()` удаляет (молчаливое удаление файла разработчика опаснее) |
| Расширение | берётся из имени файла | выбирается по содержимому |
| HTML и SVG | принимаются | запрещены по умолчанию |
| Несуществующая или неготовая конверсия в `getUrl()` | исключение или URL несуществующего файла | URL оригинала |
| `generated_conversions` | `имя => bool` | `имя => файл\|false`; `getGeneratedConversions()` возвращает `имя => bool` |
| Несохранённая модель | файл ставится в ожидание | исключение: сначала `save()` |
| Загрузка пачкой | `with('media')` | `with('media')` при атрибуте `#[MorphMany]` на модели, иначе один запрос на экземпляр |
| Очередь | очереди Laravel | `TaskDispatcher` Neo (без гарантий доставки), либо синхронно |
| Конверсии, зависящие от драйвера Imagick/ffmpeg (PDF, видео) | есть | через свой `ImageGenerator` |
| Адаптивные картинки (`srcset`), оптимизаторы, `media-library:*` кроме regenerate/clean/clear | есть | не входят |

## Интеграция с Admin

Поля `File` и `Image` админки умеют хранить файлы в Media. Без вызова `media()` они работают по-старому (путь в колонке), поэтому существующие ресурсы не меняются. Модель должна подключать `InteractsWithMedia`.

```php
Image::make('Обложка')->media('cover', 'thumb');         // один файл; превью — конверсия thumb
File::make('Документы')->media('docs')->multiple(10);    // до 10 файлов за отправку формы
```

| Метод | Назначение |
|-------|------------|
| `media(string $collection = 'default', string $conversion = '')` | Включает режим Media: коллекция и конверсия для превью |
| `multiple(int $max = 10)` | Несколько файлов; без вызова — один, новая загрузка заменяет старый |
| `conversion(string $name)` | Конверсия для превью в таблице и форме |
| `maxKb(int $kb)`, `accept(string $mime)` | Как у обычного `File` |

Как это работает:

- Поле виртуальное: у него нет колонки, оно не попадает в запрос таблицы, сортировку и фильтры (`Field::$virtual`).
- Проверка при сохранении идёт по правилам коллекции модели (`acceptsMimeTypes`, `maxFileSize`, запрещённые типы) через `MediaGuard`; ошибка показывается под полем.
- Сохранение: отмеченные галочкой «удалить» файлы стираются (только файлы этой записи), затем добавляются загруженные. У поля с одним файлом новая загрузка заменяет прежний файл.
- Таблица: превью всех строк страницы читаются одним запросом (`Field::preload()`), без N+1.
- Страница записи показывает превью (`Image`) или ссылки (`File`).
- При окончательном удалении записи файлы стирает `CascadeDelete`; мягкое удаление файлы сохраняет.
- `multiple($max)` ограничивает число файлов в одной отправке формы, а не общее количество у записи; общий предел задайте коллекцией `onlyKeepLatest($n)`.

## Что не входит

- Общие файлы для нескольких моделей (таблица-связка `mediables`), привязка к сайту (`site_id`) и переводы подписей (`media_translations`). В спецификации CMS эти данные должны подключаться расширением таблицы `media` через `Schema::extend` и собственным провайдером; ядро модуля менять не придётся.
- Адаптивные картинки (`srcset`), оптимизаторы (`jpegoptim`, `pngquant`), водяные знаки, видеоконверсии.
- HTTP-загрузка по URL (`addMediaFromUrl`): нужна защита от SSRF, поэтому делается отдельным решением. Скачайте файл своим кодом и передайте строкой в `addMediaFromString()`.
- Поля Admin внутри `Repeater`: режим Media работает только у полей верхнего уровня формы.
- Нарезка загрузок по частям (chunked upload) и ресуммируемые загрузки.

## Тесты

`neo/Information/Media/Tests/MediaTest.php` и `MediaAdminFieldsTest.php` (общие помощники в `TestHelpers.php`; подключение: `base_path('neo/Information/Media/Tests')` в `app/Config/Console.php`). Окружение: sqlite `:memory:`, memory-диски и временный локальный диск. Покрыто:

- очистка имён и выбор расширения (`FileName`);
- сохранение файла и записи, `UploadedFile` с подложным именем и типом, строка, поток, base64, очистка временных файлов;
- отказы: нет файла, несохранённая модель, размер, запрещённые типы (HTML, SVG, исполняемый), правила коллекции, откат записи при сбое диска;
- чтение: порядок, фильтры, изоляция моделей, запасной URL, один запрос на экземпляр, свойства с точечной нотацией, `UuidPathGenerator`;
- коллекции: `singleFile`, `onlyKeepLatest`, `clearMediaCollection*`;
- конверсии: размер, формат, имя, коллекционные конверсии, сбой одной не ломает остальные, не-картинки, отдельный диск, фон (`TaskDispatcher`);
- удаление: файлы и каталоги, удаление вместе с моделью, `shouldDeletePreservingMedia`, `copy`, `move`;
- команды `media:regenerate`, `media:clean`, `media:clear` на настоящем локальном диске;
- поля Admin: проверка по правилам коллекции, лимит файлов, замена и удаление, чужие id, `load`/`toForm`, пакетное превью в таблице.
