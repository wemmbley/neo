<div class="mb-5" @if($field->errorPath) w-class="{ 'admin-invalid': {{ $field->errorPath }}.length > 0 }" @endif>
    <label class="mb-2 block text-sm font-medium text-[#52606d]">{{ $field->label }}@if($field->isRequired()) <span class="text-red-500">*</span>@endif</label>

    <div class="admin-rep space-y-2.5" w-drag="{ mode: 'list', handle: '.admin-rep-grip', itemKey: '_k' }" w-drag-list="{{ $field->path }}">
        <div w-for="row, i in {{ $field->path }} traceby row._k" class="admin-rep-row"@if($field->indentKey()) style="margin-left: {!! '{{ (row.' . $field->indentKey() . ' || 0) * ' . $field->indentStep() . ' }}' !!}px"@endif>
            <span class="admin-rep-grip" title="{{ __('admin::ui.repeater.drag') }}" aria-label="{{ __('admin::ui.repeater.drag') }}">
                <i class="fa-solid fa-grip-vertical"></i>
                <b class="admin-rep-n">@{{ i + 1 }}</b>
            </span>
            <input type="hidden" name="{{ $field->name }}[@{{ i }}][_k]" value="@{{ row._k }}">
            @php($sections = $field->sections())
            <div class="admin-rep-body min-w-0 flex-1">
                @if(count($sections) > 1)
                    {{-- Верхний ряд табов строки (секции) --}}
                    <div class="admin-rep-tabs mb-3 flex flex-wrap gap-1 border-b border-[#e5e9f0]">
                        @foreach($sections as $n => $section)
                            <button type="button" w-on="click:rowSet('{{ $field->name }}', i, '_t', {{ $n }})"
                                    w-class="{ 'border-[#2d7ff9] font-medium text-[#1d2733]': (row._t || 0) === {{ $n }}, 'border-transparent text-[#52606d] hover:text-[#1d2733]': (row._t || 0) !== {{ $n }} }"
                                    class="-mb-px border-b-2 px-3 py-1.5 text-[13px] transition">{{ $section['title'] }}</button>
                        @endforeach
                    </div>
                @endif

                @foreach($sections as $n => $section)
                    <div class="grid gap-x-4 md:grid-cols-2" @if(count($sections) > 1) w-class="{ 'hidden': (row._t || 0) !== {{ $n }} }" @endif>
                        @foreach($section['items'] as $item)
                            @php($child = $item['field'])
                            @php($hidden = $field->hiddenWhen($child->name))
                            @if($item['langs'] !== [])
                                {{-- Нижний ряд табов: значение на каждом языке (как на записях) --}}
                                @php($first = $item['langs'][0]['code'])
                                <div class="md:col-span-2">
                                    <div class="admin-rep-langs mb-2 flex flex-wrap gap-1 border-b border-[#e5e9f0] bg-white">
                                        @foreach($item['langs'] as $lang)
                                            <button type="button" w-on="click:rowSet('{{ $field->name }}', i, '_l', '{{ $lang['code'] }}')"
                                                    w-class="{ 'border-[#2d7ff9] font-medium text-[#1d2733]': (row._l || '{{ $first }}') === '{{ $lang['code'] }}', 'border-transparent text-[#52606d] hover:text-[#1d2733]': (row._l || '{{ $first }}') !== '{{ $lang['code'] }}' }"
                                                    class="-mb-px inline-flex items-center gap-2 border-b-2 px-3 py-1 text-[13px] transition">{!! $lang['flag'] !!}{{ $lang['label'] }}</button>
                                        @endforeach
                                    </div>
                                    @foreach($item['langs'] as $lang)
                                        @php($variant = $field->field($lang['field']))
                                        @if($variant)
                                            <div w-class="{ 'hidden': (row._l || '{{ $first }}') !== '{{ $lang['code'] }}' }">{!! $variant->render(['tag' => $tags[$field->name . '.' . $variant->name] ?? null, 'tags' => $tags]) !!}</div>
                                        @endif
                                    @endforeach
                                </div>
                            @else
                                <div class="{{ $child instanceof \Modules\Admin\Fields\File || $child instanceof \Modules\Admin\Fields\Textarea ? 'md:col-span-2' : '' }}" @if($hidden !== '') w-class="{ 'hidden': {{ $hidden }} }" @endif>{!! $child->render(['tag' => $tags[$field->name . '.' . $child->name] ?? null, 'tags' => $tags]) !!}</div>
                            @endif
                        @endforeach
                    </div>
                @endforeach
            </div>
            <button type="button" w-on="click:removeRow('{{ $field->name }}', i)" class="admin-rep-del" title="{{ __('admin::ui.common.delete') }}" aria-label="{{ __('admin::ui.common.delete') }}">
                <i class="fa-solid fa-trash-can"></i>
            </button>
        </div>
    </div>

    <button type="button" w-on="click:addRow('{{ $field->name }}')" class="admin-rep-add">
        <i class="fa-solid fa-plus"></i>{{ __('admin::ui.common.add') }}
    </button>

    @if($field->help)
        <p class="mt-1 text-xs text-[#8795a8]">{{ $field->help }}</p>
    @endif
    @if($field->errorPath)
        <p w-for="m in {{ $field->errorPath }}" class="mt-1.5 text-xs font-medium text-red-600"><i class="fa-solid fa-circle-exclamation mr-1"></i>@{{ m }}</p>
    @endif
</div>
