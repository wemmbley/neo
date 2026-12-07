@extends('cms::Layout')
@section('content')
    <h1>{{ __('cms::cms.theme.not_found') }}</h1>
    <p>{{ __('cms::cms.theme.not_found_text') }}</p>
    <p><a href="{{ $homeUrl ?? '/' }}">{{ __('cms::cms.theme.to_home') }}</a></p>
@endsection
