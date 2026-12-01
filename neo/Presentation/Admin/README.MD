# Admin

Админ-панель Neo на Wex + Quas. Спецификация: docs/Specifications/Admin Specification.md.

* Провайдер: `Neo\Presentation\Admin\AdminServiceProvider` (в `app.providers`), конфиг `app/Config/Admin.php`.
* Ресурсы: `app/Admin/*Resource.php` (наследники `Resource`), дашборд `app/Admin/Dashboard.php`.
* Адрес `/admin`, группа middleware `admin` (сессия, CSRF, лимитер `admin`, `http.admin_rate_limit`).
* Вход: `/admin/login`; доступ у роли `auth.authorization.admin_role`; права записей через Policy модели
  (`viewAny, view, create, update, delete`; `restore`/`forceDelete` проверяются как `delete`).
* Мягкое удаление: `#[SoftDeletes]` на модели + колонка `deleted_at`. Корзина: вкладка «Удалённые»;
  автоочистка через `admin.trash_days` дней (вероятностно при открытии корзины) и `php cli admin:flush [--force] [--expired]`.
* Колонка из связи «к одному»: `Text::make('Статус', 'order.status')`. Связь должна быть объявлена в модели,
  иначе `LogicException` при первом открытии любой страницы админки.
* Фильтры, сортировка и поиск списка: ядро ResourceAPI в процессе (`Query\DataTableQuery`), без HTTP к API.
* Клиент: `public/Resources/JS/admin.js` + плагины Wex рядом (`wex-*.min.js`).
* UI-директория `admin.ui` (по умолчанию `app/Admin/UI`): `Fields/` — свои поля и замена базовых (одноимённый файл,
  например `Fields/Text.blade.php`, заменяет `admin::fields.text`; регистр имени не важен), `Widgets/` — шаблоны виджетов
  (`protected string $view = 'TotalUsers'` → `UI/Widgets/TotalUsers.blade.php`), `Partials/` — замена частей каркаса
  (`toolbar`, `sidebar`, `menu-link`, `panel`, `tabs`). Папка подключается к движку шаблонов как `admin-ui::`.
* Меню: ресурсы с `$group` собираются в выпадающий список (`$groupIcon` — иконка группы), без группы — обычные ссылки.
  Бейдж пункта: метод `badge()` ресурса (`return User::query()->count();`, `null` — скрыть, можно вернуть
  `['text' => 5, 'class' => 'bg-red-100 text-red-700']`). Цвет по умолчанию: `public static ?string $badgeClass` ресурса
  или `admin.menu.badge_class`.
* Верхняя панель: `admin.toolbar` (`site` — ссылка на сайт рядом с логотипом, `links`, `right`) и `Partials/toolbar.blade.php`.
* Группа middleware `admin` (cookies, сессия, CSRF, лимитер `admin`) создаётся AdminServiceProvider; своя —
  `http.middleware.groups.admin`.
* Отсеки меню: `public static ?string $section = 'Контент'` — заголовок над пунктами и отступ под ними (ресурсы с одним
  значением идут одним отсеком, без значения — безымянным сверху). Внутри отсека пункты — ссылки или выпадающие группы
  (`$group`). Вложенность не ограничена: `$group = 'Пользователи/Доступ'` — группа внутри группы (`menu-node` включает себя рекурсивно).


* Поле `Boolean`: стилизованная галка, `->switch()` — переключатель, `->timestamp()` — колонка с датой (напр. `email_verified_at`).
* Массовый выбор в таблице: кнопка «Экспорт CSV» (пока заглушка с сообщением).
* `php cli admin:publish [имя|partials|fields|all] [--force]` копирует встроенные шаблоны в `admin.ui` для правки.
* Период дашборда принадлежит конкретному дашборду: метод `range()` в его классе возвращает `Range::today()`, `days(7)->default()`,
  `months(6, 'Полгода')`, `years(1)`, `all()`, `Range::make('key', 'Подпись', fn () => [от, до])` или короткую запись
  `'6m' => 'Полгода'`. Нет метода `range()`: переключателя нет, виджеты показывают свои данные по умолчанию (`data()`).
  Вёрстка переключателя: `php cli admin:publish range-switch` (нужен атрибут `data-range`). События страницы: `admin:range`, `admin:ready`.
* Виджет реагирует на смену периода внутри своего класса: `switcher(?string $from, string $to, Admin $admin): ?array` (общий)
  и/или `onSwitch7d()`, `onSwitchAll()`, `onSwitchMyRange()` (по методу на период). Вернули массив: он заменяет `data()`; `null`: остаётся `data()`.
  Внутри можно менять виджет: `$this->view()`, `$this->class()`, `$this->with()`. `$from` — период, с которого переключились.
* Переводы: `Lang/Ru|En|Ua/Ui.php`, ключи `__('admin::ui.table.showing')`. Язык: `lang.locale`. Свой комплект: `php cli admin:publish lang` →
  `admin.lang` (заменяет встроенный). Строки DataTable подаются в него через опцию `labels`.
* Меню: маячок у закрытой группы с бейджами настраивается `admin.menu.dot` (`enabled`, `class`, `hide_open`) и в ресурсе
  `$badgeDot` / `$badgeDotClass`.
* Роли: `devops` (вход в админку `admin.access` + `monitoring.view`). Мониторинг: пункт «Система → Мониторинг» и `/admin/monitoring` только
  при праве `monitoring.view`. В карточке пользователя (право `user.permissions`) выбираются роли и точечные права этому пользователю.
* Поля со связями через pivot: `Field::loadUsing(fn (Model $m) => ...)` и `saveUsing(fn (Model $m, $value, $request) => ...)`.
* Поле `Select`: `->dual()` двойной список (слева доступные, справа выбранные), `->tags(['read', 'create'])` теги (Enter или запятая добавляют,
  двойной клик переименовывает, × удаляет). Фронт: `wex-smart-select` с режимами `mode: 'dual'` и `tags: true`.
* Свёртка списка: `Resource::collapseBy()` (`['column' => 'name', 'separator' => '.']`) собирает `user.read`, `user.create` в строку «user»
  (в строке `_items` и `_count`; id строки: наименьший id группы). Хуки ресурса: `deleting(Model)` перед удалением, `filling(Request, ?Model, array)`
  перед записью модели. Поле со своей загрузкой/записью: `loadUsing()` и `saveUsing()`.
* Меню: `Resource::$sectionOrder`, `$groupOrder`, `$order` задают порядок отсеков, групп и пунктов; список названий отсеков в `admin.menu.sections`
  главнее. Подписи ресурсов, групп, отсеков, полей, подсказок и периодов можно писать ключом перевода (`'admin.users.label'`): он переводится
  по текущему языку (app/Lang/Ru|En|Ua/Admin.php), обычный текст остаётся как есть.
