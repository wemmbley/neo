@if($node['type'] === 'group')
    <details class="gb-group {{ $node['active'] ? 'is-active' : '' }}" @if($node['active']) open @endif>
        <summary title="{{ $node['title'] }}">
            <span class="gb-ico">{!! $node['icon'] !!}</span>
            <span class="gb-label">{{ $node['title'] }}</span>
            @if($node['dot'])<span class="gb-badge" style="min-width:8px;height:8px;padding:0;line-height:8px"></span>@endif
            <i class="fa-solid fa-chevron-right gb-chev"></i>
        </summary>
        <ul class="gb-sub">
            @foreach($node['items'] as $child)
                <li>@include($admin->view('Menu.Node'), ['node' => $child])</li>
            @endforeach
        </ul>
    </details>
@else
    @include($admin->view('Menu.Link'), ['item' => $node])
@endif
