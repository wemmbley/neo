<a href="{{ $item['url'] }}" @if(!empty($item['target'])) target="{{ $item['target'] }}" rel="noopener" @endif
   class="admin-nav-link flex items-center gap-3 rounded-md px-3 py-2 text-sm transition {{ $item['active'] ? 'bg-white font-medium text-[#1d2733] shadow-sm' : 'text-[#52606d] hover:bg-white/70 hover:text-[#1d2733]' }}">
    <span class="flex w-4 justify-center {{ $item['active'] ? 'text-[#2d7ff9]' : 'text-[#8795a8]' }}">{!! $item['icon'] !!}</span>
    <span class="truncate">{{ $item['label'] }}</span>
    @if($item['badge'])
        <span class="ml-auto rounded-full px-2 py-0.5 text-[11px] font-semibold leading-none {{ $item['badge']['class'] }}">{{ $item['badge']['text'] }}</span>
    @endif
</a>
