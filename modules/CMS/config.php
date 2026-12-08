<?php

declare(strict_types=1);

/**
 * Настройки CMS. Копия для правки: app/Config/CMS.php (публикация: тег `cms`).
 * Значения приложения сильнее значений модуля.
 */
return [
    #
    # Модуль включён. false: провайдер ничего не регистрирует (ни маршрутов, ни ресурсов, ни прав),
    # админка и ядро работают как без CMS.
    #
    'enabled' => env('CMS_ENABLED', true),

    #
    # Язык мастер-контента по умолчанию (меняется в админке: «Система → Языки сайта»).
    #
    'default_locale' => 'ru',

    #
    # Языки, которые можно включить в админке («Система → Языки сайта»). Код (ISO 639-1) => name: название языка на нём самом,
    # flag: код флага (см. Support/Flags; незнакомый код рисуется серой плашкой), lang: папка переводов интерфейса
    # (Lang/Ua для украинского), og: значение og:locale. Свой язык добавляется одной строкой.
    #
    'locales' => [
        'catalog' => [
            'ru' => ['name' => 'Русский', 'flag' => 'ru', 'lang' => 'ru', 'og' => 'ru_RU'],
            'en' => ['name' => 'English', 'flag' => 'gb', 'lang' => 'en', 'og' => 'en_US'],
            'uk' => ['name' => 'Українська', 'flag' => 'ua', 'lang' => 'ua', 'og' => 'uk_UA'],
            'de' => ['name' => 'Deutsch', 'flag' => 'de', 'lang' => 'en', 'og' => 'de_DE'],
            'fr' => ['name' => 'Français', 'flag' => 'fr', 'lang' => 'en', 'og' => 'fr_FR'],
            'es' => ['name' => 'Español', 'flag' => 'es', 'lang' => 'en', 'og' => 'es_ES'],
            'it' => ['name' => 'Italiano', 'flag' => 'it', 'lang' => 'en', 'og' => 'it_IT'],
            'pl' => ['name' => 'Polski', 'flag' => 'pl', 'lang' => 'en', 'og' => 'pl_PL'],
            'pt' => ['name' => 'Português', 'flag' => 'pt', 'lang' => 'en', 'og' => 'pt_PT'],
            'tr' => ['name' => 'Türkçe', 'flag' => 'tr', 'lang' => 'en', 'og' => 'tr_TR'],
            'kk' => ['name' => 'Қазақша', 'flag' => 'kz', 'lang' => 'ru', 'og' => 'kk_KZ'],
            'ro' => ['name' => 'Română', 'flag' => 'ro', 'lang' => 'en', 'og' => 'ro_RO'],
            'nl' => ['name' => 'Nederlands', 'flag' => 'nl', 'lang' => 'en', 'og' => 'nl_NL'],
            'cs' => ['name' => 'Čeština', 'flag' => 'cz', 'lang' => 'en', 'og' => 'cs_CZ'],
            'bg' => ['name' => 'Български', 'flag' => 'bg', 'lang' => 'ru', 'og' => 'bg_BG'],
        ],
    ],

    #
    # Витрина сайта. home: CMS сама выводит главную (список записей темы) вместо заглушки фреймворка;
    # false оставляет маршрут «/» приложению. per_page: записей на страницу списка (главная, рубрики, метки).
    #
    'front' => [
        'home' => true,
        'per_page' => 10,
    ],

    #
    # Тема сайта: папка src/UI/Themes/{active}. В ней Layout (хедер, футер и другие блоки), Pages (Blade страниц),
    # при желании свой Post.blade.php, которым тема переопределяет вывод записи. Имена Blade-файлов с заглавной буквы.
    # Шаблоны темы доступны как theme::Layout.Header, theme::Pages.About.
    #
    'theme' => [
        'active' => env('CMS_THEME', 'Minimalism'),
        'path' => base_path('src/UI/Themes'),
    ],

    #
    # Ресурсы админки CMS. Свой ресурс с тем же slug заменяет встроенный: создайте, например,
    # app/Admin/CMS/Resources/PageResource.php, унаследуйте Modules\CMS\Admin\Resources\PageResource
    # и переопределите extraFields(), чтобы добавить поля страницам.
    #
    'resources' => [
        'path' => base_path('app/Admin/CMS/Resources'),
        'namespace' => 'App\\Admin\\CMS\\Resources',
    ],

    #
    # Записи. Один Blade-файл на все записи темы: {тема}/Blog/Post.blade.php (вкладка «Прототип» записи правит именно его).
    # Пока файла нет, запись выводит встроенный cms::Post. stub: с чего начинается «Прототип», если файла ещё нет.
    #
    'post' => [
        'directory' => 'Blog',
        'template' => 'Post',
        'stub' => <<<'BLADE'
@include('theme::Layout.Header')

<main class="mx-auto w-full max-w-3xl px-4 py-12">
    <article itemscope itemtype="http://schema.org/NewsArticle">
        <meta itemprop="mainEntityOfPage" content="{{ $seo['url'] }}">
        <meta itemprop="author" content="{{ $siteName }}">
        <meta itemprop="publisher" content="{{ $siteName }}">
        @if($cover)<meta itemprop="image" content="{{ $cover }}">@endif
        <h1 class="text-4xl font-semibold leading-tight tracking-tight" itemprop="headline">{{ $title }}</h1>
        <div class="mt-3 text-sm text-slate-500">
            <time class="time sct" itemprop="datePublished" content="{{ $published['iso'] }}" data-format="%j% %m% %y%, %h%:%i% %tz%" datetime="{{ $published['datetime'] }}">{{ $published['text'] }}</time>
            <meta itemprop="dateModified" content="{{ $modified['iso'] }}">
        </div>
        @if($cover)<img class="mt-8 w-full rounded-lg" src="{{ $cover }}" alt="{{ $title }}">@endif
        <div class="mt-8 space-y-4 text-lg leading-relaxed" itemprop="articleBody">{!! $html !!}</div>
    </article>
</main>

@include('theme::Layout.Footer')
BLADE,
    ],

    #
    # Страницы. Эти настройки можно переопределить в app/Config/CMS/Page.php (вернуть массив с нужными ключами).
    #
    'page' => [
        # Папка страниц внутри темы.
        'directory' => 'Pages',

        # Право на вкладку «Прототип» (редактор Blade). Blade выполняет PHP на сервере, поэтому по умолчанию только admin и root.
        'blade_permission' => 'page.blade',

        # Адреса в корне сайта, которые страница занять не может (служебные и маршруты модулей).
        'reserved' => ['admin', 'api', 'post', 'preview', 'category', 'tag', 'login', 'logout', 'register', 'resources', 'storage', 'docs', 'cms', 'sitemap', 'robots'],

        # Содержимое нового Blade-файла страницы. Хедер и футер подключаются автоматически: так тема отвечает за общую разметку,
        # а страница только за свою часть. В файле доступен $page со всеми полями ресурса ($page->title и т.д.).
        'stub' => <<<'BLADE'
@include('theme::Layout.Header')

<main class="mx-auto w-full max-w-3xl px-4 py-12">
    <h1 class="text-3xl font-semibold">{{ $page->title }}</h1>
</main>

@include('theme::Layout.Footer')
BLADE,
    ],

    #
    # Значения настроек по умолчанию (то, что сохранили в админке, перекрывает их). Читаются через cms_setting('группа.ключ').
    #
    'settings' => [
        # Тема: active = папка в src/UI/Themes; меняется в «Внешний вид → Тема».
        'theme' => [
            'active' => env('CMS_THEME', 'Minimalism'),
        ],
        'site' => [
            'site_name' => null,   // null: берётся app.name
            'tagline' => '',
            'description' => '',
            'contact_email' => '',
            'footer_text' => '',
        ],
        # Языки: default = язык самой сущности; enabled = на какие языки появляются вкладки переводов и адреса /en/...;
        # hide_untranslated: непереведённая страница на другом языке отдаёт 404 (поисковик не видит дубли).
        'locales' => [
            'default' => 'ru',
            'enabled' => ['en', 'uk'],
            'hide_untranslated' => true,
        ],
        # SEO сайта: sitemap.xml, robots.txt, Open Graph и Schema.org.
        'seo' => [
            'noindex_site' => false,         // закрыть весь сайт от индексации (robots.txt и мета robots)
            'robots_extra' => '',            // свои строки robots.txt (после служебных)
            'default_og_image' => '',        // изображение для соцсетей, если у страницы своего нет
            'twitter_site' => '',            // @аккаунт для twitter:site
            'org_name' => '',                // Schema.org Organization: название (пусто: название сайта)
            'org_logo' => '',                // адрес логотипа
            'org_same_as' => '',             // профили в соцсетях, по одному в строке
            'sitemap_posts' => true,
            'sitemap_pages' => true,
            'sitemap_terms' => true,
        ],
        'comments' => [
            'moderate_all' => true,               // все комментарии сначала на модерацию
            'auto_approve_registered' => false,   // комментарии зарегистрированных публикуются сразу
            'moderate_first' => true,             // первый комментарий автора на модерацию
            'posts_enabled' => true,              // комментарии у записей
            'pages_enabled' => false,             // комментарии у страниц
            'max_depth' => 3,                     // глубина ответов
            'rate_limit' => 5,                    // комментариев с одного IP за 10 минут
        ],
    ],

    #
    # Свои сущности для пунктов меню типа «resource» (товары, фотоальбомы и т.д.):
    #   'products' => ['label' => 'Товар', 'items' => fn (): array => [12 => 'Кружка'], 'url' => fn (string $id): ?string => '/shop/' . $id],
    # Пункт хранится как «products:12», адрес вычисляет url().
    #
    'menus' => [
        'resources' => [],
    ],

    # Админбар на сайте для вошедшего администратора (как в WordPress). Выключить: CMS_ADMINBAR=false в .env.
    # Оформление зависит от темы админки пользователя; переопределяется файлами в src/UI/Themes/Adminbar/ (см. Services\Adminbar).
    'adminbar' => [
        'enabled' => filter_var(env('CMS_ADMINBAR', true), FILTER_VALIDATE_BOOLEAN),
    ],

    # Аналитика сайта (трекер Wex, плагин «Аналитика» админки): enabled=false отключает подключение трекера в теме.
    'tracking' => [
        'enabled' => true,
    ],

    #
    # Приватные ссылки предпросмотра («Поделиться приватной ссылкой»).
    # ttl_hours: сколько часов ссылка работает (по умолчанию 7 суток).
    #
    'preview' => [
        'ttl_hours' => 168,
    ],
];
