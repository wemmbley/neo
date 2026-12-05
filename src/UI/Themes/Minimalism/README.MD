# Тема Minimalism

Базовая тема CMS. Папка темы целиком принадлежит проекту: правьте файлы как угодно или скопируйте папку в новую тему
(`config cms.theme.active`). Имена Blade-файлов с заглавной буквы.

| Путь | Назначение |
|---|---|
| `Layout/Header.blade.php` | документ, `<head>` (SEO через `cms::Partials.Head`), шапка сайта |
| `Layout/Footer.blade.php` | подвал, закрывает документ |
| `Pages/*.blade.php` | страницы; файл создаёт админка при первом сохранении страницы, редактируется во вкладке «Прототип» |
| `Post.blade.php` | вывод записи (переопределяет встроенный `cms::Post`) |

В файле страницы доступен `$page` со всеми полями ресурса: `{{ $page->title }}`, `$page->excerpt`, `$page->seo_title`,
`$page->image`, `$page->categories`, дополнительные поля из `app/Admin/CMS/Resources`, `{!! $page->html('поле') !!}` для документа Wysiwyg.
