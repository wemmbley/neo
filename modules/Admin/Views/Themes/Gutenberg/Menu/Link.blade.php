<a href="{{ $item['url'] }}" @if(!empty($item['target'])) target="{{ $item['target'] }}" rel="noopener" @endif title="{{ $item['label'] }}" class="gb-link {{ $item['active'] ? 'is-active' : '' }}">
    <span class="gb-ico">{!! $item['icon'] !!}</span>
    <span class="gb-label">{{ $item['label'] }}</span>
    @if($item['badge'])<span class="gb-badge">{{ $item['badge']['text'] }}</span>@endif
</a>
