{{-- Админбар сайта. Подмена: src/UI/Themes/Adminbar/{Gutenberg|Light}/Bar.blade.php или src/UI/Themes/{Тема}/Adminbar/Bar.blade.php --}}
<div id="cms-adminbar" class="cmsab cmsab--{{ $bar['theme'] }}" role="navigation" aria-label="Admin bar">
    <div class="cmsab-side">
        <a class="cmsab-logo" href="{{ $bar['adminUrl'] }}" title="{{ $bar['siteName'] }}"><b>N</b></a>
        <a class="cmsab-item" href="{{ $bar['adminUrl'] }}/dashboard"><svg class="cmsab-i" viewBox="0 0 20 20" width="16" height="16" fill="currentColor" aria-hidden="true"><path d="M10 2.5 1.5 10h2.2v7h4.6v-4.5h3.4V17h4.6v-7h2.2z"/></svg><span>{{ $bar['siteName'] }}</span></a>

        @if($bar['add'] !== [])
            <div class="cmsab-has">
                <a class="cmsab-item" href="{{ $bar['add'][0]['url'] }}"><svg class="cmsab-i" viewBox="0 0 20 20" width="16" height="16" fill="currentColor" aria-hidden="true"><path d="M9 3h2v6h6v2h-6v6H9v-6H3V9h6z"/></svg><span>{{ __('admin::ui.toolbar.add') }}</span></a>
                <div class="cmsab-drop">
                    @foreach($bar['add'] as $item)
                        <a href="{{ $item['url'] }}">{{ $item['label'] }}</a>
                    @endforeach
                </div>
            </div>
        @endif

        @if($bar['edit'])
            <a class="cmsab-item" href="{{ $bar['edit']['url'] }}"><svg class="cmsab-i" viewBox="0 0 20 20" width="16" height="16" fill="currentColor" aria-hidden="true"><path d="M14.3 2.7a1.6 1.6 0 0 1 2.3 0l.7.7a1.6 1.6 0 0 1 0 2.3L7.2 15.8 3 17l1.2-4.2z"/></svg><span>{{ $bar['edit']['label'] }}</span></a>
        @endif
    </div>
    <div class="cmsab-side">
        <div class="cmsab-has">
            <a class="cmsab-item" href="{{ $bar['adminUrl'] }}/dashboard">{{ __('cms::cms.adminbar.greeting') }}, <b>{{ $bar['user']['name'] }}</b><svg class="cmsab-i cmsab-avatar" viewBox="0 0 20 20" width="20" height="20" fill="currentColor" aria-hidden="true"><path d="M10 1.5a8.5 8.5 0 1 0 0 17 8.5 8.5 0 0 0 0-17zm0 3a2.8 2.8 0 1 1 0 5.6 2.8 2.8 0 0 1 0-5.6zm0 12a6.6 6.6 0 0 1-5-2.3c.5-1.6 2.7-2.5 5-2.5s4.5.9 5 2.5a6.6 6.6 0 0 1-5 2.3z"/></svg></a>
            <div class="cmsab-drop cmsab-right">
                <span class="cmsab-muted">{{ $bar['user']['email'] }}</span>
                <a href="{{ $bar['adminUrl'] }}/dashboard">{{ __('cms::cms.adminbar.dashboard') }}</a>
                <form method="POST" action="{{ $bar['logout']['url'] }}">
                    <input type="hidden" name="_token" value="{{ $bar['logout']['csrf'] }}">
                    <button type="submit">{{ __('admin::ui.toolbar.logout') }}</button>
                </form>
            </div>
        </div>
    </div>
</div>
