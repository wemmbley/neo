<div class="mb-5" data-cms-og data-title-field="{{ $field->titleField }}" data-desc-field="{{ $field->descriptionField }}"
     data-host="{{ $field->host }}" data-ph-title="{{ __('cms::cms.seo.placeholder_title') }}" data-ph-desc="{{ __('cms::cms.seo.placeholder_desc') }}">
    <div class="mb-3 text-xs font-medium uppercase tracking-wide text-[#8795a8]">{{ __('cms::cms.seo.og_card') }}</div>
    <div class="max-w-[500px] overflow-hidden rounded-md border border-[#d5dbe5] bg-white">
        <div class="flex aspect-[1.91/1] items-center justify-center bg-[#eef1f6] text-[#a7b2c2]" data-og-img>
            @if($field->image)
                <img src="{{ $field->image }}" alt="" class="h-full w-full object-cover">
            @else
                <i class="fa-regular fa-image text-4xl"></i>
            @endif
        </div>
        <div class="border-t border-[#d5dbe5] bg-[#f2f3f5] p-3">
            <div class="text-xs uppercase text-[#65676b]">{{ $field->host }}</div>
            <div class="mt-0.5 line-clamp-2 font-semibold leading-snug text-[#1c1e21]" data-og-title></div>
            <div class="mt-0.5 line-clamp-2 text-sm text-[#65676b]" data-og-desc></div>
        </div>
    </div>
</div>
