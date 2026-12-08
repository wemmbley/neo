@foreach($nodes as $item)
    @if($item->isFolder())
        @php
            $open = false;
            foreach ($trail as $t) {
                if ($t->path === $item->path) {
                    $open = true;
                }
            }
        @endphp
        <details class="dm-folder" @if($open) open @endif>
            <summary>
                <span class="dm-chev" aria-hidden="true"></span>
                <span>{{ $item->title }}</span>
            </summary>
            <div class="dm-children">
                @include('docs::menu', ['nodes' => $item->children, 'docs' => $docs, 'trail' => $trail, 'node' => $node])
            </div>
        </details>
    @else
        <a class="dm-link @if($node && $node->path === $item->path) is-active @endif" href="{{ $docs->url($item) }}">
            @if($item->icon)
                <span class="{{ $item->icon }} dm-icon" aria-hidden="true"></span>
            @endif
            <span>{{ $item->title }}</span>
        </a>
    @endif
@endforeach
