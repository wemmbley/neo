@php
    $inRow = $field->inRow !== null;
    $dz = $inRow ? $tags[$field->inRow . '.' . $field->name] ?? $tag : $tag;
    $inputName = $inRow ? $field->inRow . '__' . $field->name . '__' : $field->name;
    $err = $inRow ? null : $field->errorPath;
@endphp
<div class="mb-5">
    <label class="mb-1 block text-sm font-medium text-[#52606d]">{{ $field->label }}@if($field->isRequired()) <span class="text-red-500">*</span>@endif</label>

    {{-- Dropzone сам показывает загруженные файлы (заменить, подписать, отредактировать, убрать, переставить), а форма получает итоговый список. --}}
    <div class="rounded-lg transition" @if($err) w-class="{ 'admin-invalid': {{ $err }}.length > 0 }" @endif>
        @if($inRow)
            <input type="hidden" name="{{ $inputName }}@{{ row._k }}__present" value="1">
            <{{ $dz }} :name="'{{ $inputName }}' + row._k" :value="{{ $field->path }}"></{{ $dz }}>
        @else
            <input type="hidden" name="{{ $inputName }}__present" value="1">
            <{{ $dz }} name="{{ $inputName }}" :value="{{ $field->path }}"></{{ $dz }}>
        @endif
    </div>

    @if($field->help)
        <p class="mt-1 text-xs text-[#8795a8]">{{ $field->help }}</p>
    @endif
    @if($err)
        <p w-for="m in {{ $err }}" class="mt-1 text-xs font-medium text-red-600"><i class="fa-solid fa-circle-exclamation mr-1"></i>@{{ m }}</p>
    @endif
</div>
