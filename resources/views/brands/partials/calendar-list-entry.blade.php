@php($entryLabel = $plan['brand'].' · '.$plan['type'].' · '.($plan['time'] ?: 'Tanpa jam').' · '.$plan['headline'])
@php($entryType = match (strtolower($plan['type'])) { 'reels' => 'Reels', 'carousel' => 'Carousel', 'single', 'single post', 'single image' => 'Single', default => $plan['type'] })
<a class="overview-event {{ $plan['is_made'] ? 'is-made' : '' }}" href="{{ $plan['preview_url'] }}" data-content-popup data-detail-url="{{ $plan['detail_url'] }}" title="{{ $entryLabel }}" aria-label="{{ $entryLabel }}">
    <span class="overview-event-avatar" aria-hidden="true"><span>{{ $plan['brand_initials'] }}</span>@if ($plan['brand_logo_url'])<img src="{{ $plan['brand_logo_url'] }}" alt="" width="26" height="26" loading="lazy" decoding="async">@endif</span>
    <span class="overview-event-copy"><span class="overview-event-type">{{ $entryType }}</span><span class="overview-event-divider" aria-hidden="true">|</span><span class="overview-event-headline">{{ $plan['headline'] }}</span></span>
</a>
