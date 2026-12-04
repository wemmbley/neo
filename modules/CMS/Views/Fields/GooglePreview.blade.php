<div class="mb-5 rounded-md border border-[#e3e7ee] bg-white p-4" data-cms-serp
     data-title-field="{{ $field->titleField }}" data-desc-field="{{ $field->descriptionField }}"
     data-prefix="{{ $field->prefix }}" data-host="{{ $field->host }}"
     data-ph-title="{{ __('cms::cms.seo.placeholder_title') }}" data-ph-desc="{{ __('cms::cms.seo.placeholder_desc') }}">
    <div class="mb-3 text-xs font-medium uppercase tracking-wide text-[#8795a8]">{{ __('cms::cms.seo.serp') }}</div>
    <div class="flex items-center gap-3">
        <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-[#eef1f6] text-xs font-semibold text-[#52606d]">{{ mb_strtoupper(mb_substr($field->siteName, 0, 1)) }}</span>
        <div class="min-w-0">
            <div class="truncate text-sm text-[#202124]">{{ $field->siteName }}</div>
            <div class="truncate text-xs text-[#4d5156]" data-serp-url>{{ $field->host }}</div>
        </div>
    </div>
    <div class="mt-2 text-[20px] leading-6 text-[#1a0dab]" data-serp-title></div>
    <div class="mt-1 text-sm leading-[22px] text-[#4d5156]" data-serp-desc></div>
</div>
