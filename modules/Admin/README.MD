# Admin — админ-панель Neo

Панель управления моделями: вы описываете **ресурс** (какие поля у модели), а список, форма, просмотр,
поиск, сортировка, корзина и экспорт появляются сами. Фронт — Wex + Quas.

Код модуля: `modules/Admin` (namespace `Modules\Admin`). Свои файлы — в `app/Admin`.

---

## Быстрый старт (3 шага)

1. **Провайдер** — добавьте в `app/Config/App.php` → `providers` (после ORM, ResourceAPI и View):
   ```php
   \Modules\Admin\AdminServiceProvider::class,
   ```
2. **Конфиг** — `app/Config/Admin.php` (пути, адрес, языки, меню).
   Модуль `Modules` должен быть в автозагрузке (`app/Config/Bootstrap.php` → `autoload.classes`: `base/modules => 'Modules'`).
3. **Ресурс** — файл `app/Admin/Resources/PostResource.php`:
   ```php
   class PostResource extends Resource
   {
       public function fields(ResourceRequest $request): array
       {
           return [
               ID::make()->sortable(),
               Text::make('Title')->rules('required', 'max:255')->sortable(),
               Boolean::make('Published'),
           ];
       }
   }
   ```
   Модель определяется по имени (`PostResource` → `Post`) или `public static ?string $model = Post::class;`.
   Откройте `/admin` (адрес — `admin.url`). Пункт меню появится сам; чтобы настроить его — см. «Меню».

Где что лежит, всегда сказано в **`app/Config/Admin.php`**: `path`/`namespace` (ресурсы), `ui` (ваши шаблоны),
`lang` (ваши переводы), `menu.class` (описание меню), `locales`, `notifications`.

---

## Поля ресурса

| Поле | Что это |
|---|---|
| `ID` | первичный ключ |
| `Text` | строка (`->type('email')`) |
| `Textarea` | многострочный текст |
| `Number` | число |
| `Password` | пароль (не показывается, пустой не перезаписывает) |
| `Boolean` | переключатель |
| `Date`, `DateTime` | дата / дата со временем |
| `Color` | выбор цвета |
| `Select` | список: `->options([...])`, `->relation(Model::class, 'name')`, `->multiple()`, `->dual()`, `->tags()` |
| `File`, `Image` | файл с путём в колонке или Media: `->media('collection')`, `->multiple(max)`, `->accept()`, `->maxKb()` |
| `Wysiwyg` | визуальный редактор |
| `Repeater` | повторяемая группа полей |
| `Group`, `Panel`, `Tab` | оформление формы: группы, панели, вкладки |

Общие методы цепочки: `rules()`, `creationRules()`, `updateRules()`, `sortable()`, `hideFromIndex()`,
`hideFromForm()`, `hideFromDetail()`, `onlyOnForms()`, `readonly()`, `default()`, `help()`, `placeholder()`,
`displayUsing()`, `fillUsing()`, `loadUsing()`, `saveUsing()`, `disableSorting()`, `disableFiltering()`, `disableSearching()`.

Что остаётся в самом ресурсе: `$model`, `$slug`, `$softDeletes`, `$perPage`, `$order`, `$badgeClass`,
методы `fields()`, `toolbar()`, `actions()`, `badge()`, `title()`, `filling()`, `deleting()`.
Название, иконка, группа и маячок **убраны из ресурса** — их задаёт меню.

---

## Меню (`app/Admin/AdminMenu.php`)

Структура меню — отдельный класс, наследник `Modules\Admin\AdminMenu` (путь в `admin.menu.class`):

```php
public function sections(): array
{
    return [
        MenuSection::make('Безопасность', fn () => [          // отсек: заголовок + отступ
            MenuList::make('Доступ', fn () => [                // выпадающий список (может быть вложенным)
                MenuItem::make('Роли', RoleResource::class)->icon('shield-halved')->withBadge(),
                MenuItem::make('Права', PermissionResource::class)->icon(svg('<svg>…</svg>')),
            ])->icon('cog', path: 'icons')->badgeNotificate(),
            MenuItem::make('Пользователи', UserResource::class)->icon('users'),   // обычная ссылка
        ]),
    ];
}
```

| Метод | Для чего |
|---|---|
| `MenuItem::make($text, Resource::class)` | пункт (без ресурса — `->url('/page')->target('_blank')`) |
| `->label('Роль')`, `->pluralLabel('Роли')` | названия записи и списка в заголовках (по умолчанию — текст пункта) |
| `->icon('users')` | Font Awesome; `'fa-regular fa-user'` — класс целиком; `svg('<svg>')` — своя разметка; `icon('cog', path: 'icons')` — `public/Resources/icons/cog.svg` |
| `->withBadge()` | показать бейдж; значение — `Resource::badge()` |
| `->badgeClass('bg-red-100 text-red-700')` | цвет бейджа |
| `MenuList::make($text, fn)` | выпадающий список, внутри пункты и другие списки |
| `->badgeNotificate(true)` | синий маячок у закрытого списка, если внутри есть бейджи (по умолчанию `admin.menu.dot.enabled`) |
| `MenuSection::make($text, fn)` | отсек меню |

Тексты можно писать ключами перевода (`admin.roles.plural`) — переведутся по языку.
Ресурсы, которых нет в меню, не пропадают: идут безымянным отсеком (`admin.menu.auto = false` отключает).

### Бейдж
По умолчанию `Resource::badge()` возвращает число записей модели ресурса. Переопределите, чтобы считать иначе:
```php
public function badge(): int { return User::query()->where('active', true)->count(); }
```
Можно вернуть `null` (скрыть) или `['text' => 5, 'class' => 'bg-red-100 text-red-700']`.

---

## Как заменить любой элемент админки

Положите одноимённый файл в UI-директорию (`admin.ui`, по умолчанию `app/Admin/UI`) — он заменит встроенный целиком.
Имена папок и файлов — **с большой буквы**.

| Что заменить | Файл |
|---|---|
| Боковое меню | `app/Admin/UI/Menu/Menu.blade.php` |
| Шапка (выход, язык, уведомления) | `app/Admin/UI/Menu/Toolbar.blade.php` |
| Пункт / список меню | `Menu/Link.blade.php`, `Menu/Node.blade.php` |
| Флажок языка, колокольчик | `Menu/Language.blade.php`, `Menu/Notifications.blade.php` |
| Панель, вкладки, переключатель периода | `Partials/Panel`, `Partials/Tabs`, `Partials/RangeSwitch` |
| Поле формы | `Fields/Text.blade.php` и т. д. |
| Страницы и каркас | `Pages/Index`, `Pages/Form`, `Pages/Show`, `Pages/Delete`, `Pages/Dashboard`, `Pages/Login`, `Layout.blade.php` |
| Виджет дашборда | `Widgets/<Имя>.blade.php` |

Скопировать встроенный шаблон для правки: `php cli admin:publish toolbar` (или `menu`, `partials`, `fields`, `all`, `lang`).

---

## Язык и уведомления

* **Язык** — флажок в шапке: показывает текущий язык, по клику список. Из коробки `ua`, `en`, `ru`
  (`admin.locales`). Выбор хранится в сессии. Переводы — `Lang/Ua|En|Ru/Ui.php`, свои — в `admin.lang`.
* **Уведомления** — колокольчик со счётчиком, список и кнопка «Прочитать все». Пока заглушка: пусто.
  Источник — класс с методом `items(Admin $admin): array` в `admin.notifications.provider`
  (элементы: `id`, `title`, `text`, `time`, `url`).

---

## Прочее
* Дашборд и виджеты: `app/Admin/Dashboards`, `app/Admin/Widgets`.
* Мониторинг: пункт «Система → Мониторинг» для права `monitoring.view`.
* Права: политика модели (`viewAny`, `update`, …); вход в админку — роль admin или право `admin.access`.
* Перезапустите сервер (Swoole) после правки меню, конфига и переводов: описание меню читается один раз на процесс.

## Картинки и файлы

`Image` открывает в Dropzone редактор (обрезка, поворот, фильтры, alt и имя файла). Настройка в ресурсе:

```php
Image::make('Обложка', 'cover')->media('cover', 'thumb')
    ->cropper(16 / 9)                       // пропорция; cropper(1, lock: true) — нельзя менять
    ->filters(['grayscale', 'sepia'])       // filters() — все; filters(false) — без фильтров
    ->output('image/webp', 0.85, 1920);     // формат, качество, макс. ширина
Image::make('Фото', 'photo')->withoutEditor();   // грузить как есть
Image::make(...)->editor(['extensions' => ['crop'], 'meta' => ['name']]); // любые опции Dropzone.editor
```

Форма присылает итоговый список (`{name}_items`): убранные файлы удаляются, порядок и alt сохраняются (Media: порядок
и custom property `alt`). Прежняя картинка считается заполнением `required`.

`Repeater` принимает `Image`/`File` (путь на диске, не `->media()`), строки переставляются за ручку; убранные
и заменённые файлы удаляются после сохранения. Ошибки на скрытой вкладке: открывается первая вкладка с ошибкой,
в заголовке — счётчик.

## Темы админки

`gutenberg` (по умолчанию, навигация как в WordPress) и `light` (прежний вид). Выбор в верхней панели запоминается за администратором (`admin_user_layouts`, слот `_ui`) и в cookie. По умолчанию: `ADMIN_THEME` в `.env`. Список тем: `config admin.themes`. Шаблоны темы лежат в `Views/Themes/{Код}/` (Style, Menu/Toolbar, Menu/Menu, Menu/Node, Menu/Link); недостающие берутся базовые. Свою замену можно положить в UI-директорию приложения: `Themes/{Код}/Menu/Toolbar.blade.php`.

`Repeater`: `->tabs()`, `->languages()`, `->when()`, `->indent()` — табы внутри строки (верхний ряд — секции, нижний — языки).
