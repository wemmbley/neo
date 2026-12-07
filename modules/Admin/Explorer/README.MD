# Проводник (Explorer)

Универсальный файловый менеджер админки: дерево папок, плитка и список, поиск и сортировка, контекстное меню (правый клик),
загрузка (кнопка и перетаскивание из ОС), перенос файлов в папки мышью, переименование (с предупреждением при смене расширения),
редактор изображений (`wex-image-editor`: кадрирование и фильтры), клавиатура (F2, Delete, Enter, Backspace, Ctrl+A).

Проводник ничего не знает о том, что лежит в папках. Это решает **провайдер**:

```php
use Modules\Admin\Explorer\Explorer;

Explorer::register('media', MediaProvider::class);   // откроется по /admin/explorer/media
```

Провайдер реализует `Modules\Admin\Explorer\Provider` (см. докблок интерфейса: формат записей папок и файлов, права
`view | upload | createFolder | rename | move | edit | delete`). Что провайдер не разрешил, того в интерфейсе нет, а сервер
отвечает 403. Ссылка в меню: `MenuItem::make('Медиа')->url(Explorer::url('media'))->icon('images')`.

API (общий для всех провайдеров, JSON): `GET /explorer/{ключ}/api/list?folder=&q=&sort=`,
`POST /explorer/{ключ}/api/{folder.create | folder.rename | folder.delete | upload | file.rename | file.move | file.replace | file.delete}`.

Клиент встраивается и в другие места (например, окно выбора картинки): `AdminExplorer.mount(element, {api, abilities, strings, onOpen})`.
Папки бывают трёх видов: `folder` (обычная), `uploads` (папка загрузок пользователей, со своим значком облака) и `virtual`
(подборка без своего каталога: загружать и создавать папки нельзя).
