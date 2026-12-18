{{-- Desktop page header (style B): title, one-line description, actions on the right. --}}
@props(['title', 'subtitle' => null, 'back' => null, 'backLabel' => null])
<header {{ $attributes->merge(['class' => 'rn-d-page-head']) }}>
    <div class="rn-d-page-head-text">
        @if($back)
            <a class="rn-d-page-back" href="{{ $back }}"><i class="ri-arrow-left-line" aria-hidden="true"></i>{{ $backLabel ?? __('common.back') }}</a>
        @endif
        <h1>{{ $title }}</h1>
        @if($subtitle)<p>{{ $subtitle }}</p>@endif
    </div>
    @isset($actions)
        <div class="rn-d-page-head-actions">{{ $actions }}</div>
    @endisset
</header>
