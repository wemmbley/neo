# CMS: контент-модуль Neo

Страницы, записи, таксономии, комментарии, меню, медиа, SEO и темы поверх админки.
Спецификация: [docs/Specifications/Modules/CMS Specification.md](../../docs/Specifications/Modules/CMS%20Specification.md).

Код модуля: `modules/CMS` (пространство имён `Modules\CMS`).

## Подключение

1. Провайдер в `app/Config/App.php` → `providers` (после `AdminServiceProvider`):
   ```php
   \Modules\CMS\CMSServiceProvider::class,
   ```
2. Настройки: `app/Config/CMS.php` (публикация: тег `cms`). `cms.enabled = false` полностью отключает модуль.
3. Роли и права: `php cli db:seed` (сидер ядра вызывает сидер CMS через `database.module_seeders`).

## Независимость слоёв

| Слой | Знает про |
|---|---|
| Ядро (пользователи, RBAC) | никого |
| Админка | ядро |
| CMS | ядро; к админке подключается, если она есть |

CMS регистрирует в админке свои ресурсы (`Registry::addSource`), отсеки меню (`AdminMenu::extend`) и пункты
выпадающего списка «Добавить» (`admin.toolbar.add`). Админка про CMS ничего не знает.

## Роли и права

| Роль | Права |
|---|---|
| root | всё (суперадмин, `auth.authorization.super_admin_role`), единственный правит права |
| admin | пользователи и роли без `user.permissions` + все права CMS |
| editor | записи (читать, создавать, править); наследует seo, marketer |
| seo | мета-теги записей и страниц; наследует marketer |
| marketer | диагностика посетителей (`visitors.view`) |
| moderator | пул модерируемых комментариев |
| devops | вход в админку и мониторинг |

## Итерации

0. Фундамент: модуль, провайдер, хуки админки, RBAC.
1. permalinks, seo_meta, таксономии, Post, ревизии, preview-ссылки.
2. Page и Blade-редактор.
3. Comments, SiteSettings.
4. Menus, Medialibrary.
5. Локализация.
6. SEO-инфраструктура, Cache, Audit Log.
7. Темы.
