@props(['shape', 'render' => null])

<section class="apartment" id="model" data-apartment="{{ json_encode([...Arr::only($shape, ['polygon', 'outline', 'rooms', 'openings']), 'render' => $render]) }}" aria-labelledby="model-title">
    <div class="wrap apartment-grid">
        <div class="apartment-text">
            <h2 id="model-title" data-split>{{ __('site.model.title') }}</h2>
            <p class="lede apartment-3d">{{ __('site.model.text') }}</p>
            <ul class="apartment-rooms">
                @foreach ($shape['rooms'] as $room)
                    @php $name = __('catalog.room.'.$room['kind']); @endphp
                    <li>
                        <button type="button" data-room="{{ $name }}" aria-pressed="false" disabled>
                            <span>{{ $name }}</span><span>{{ Number::format($room['area'], locale: app()->getLocale()) }} {{ __('catalog.ui.sqm') }}</span>
                        </button>
                    </li>
                @endforeach
            </ul>
        </div>
        <div class="apartment-stage apartment-3d" data-stage role="group" aria-label="{{ __('site.model.title') }}">
            <p class="apartment-wait">{{ __('site.model.loading') }}</p>
            <div class="labels" data-labels aria-hidden="true"></div>
            <div class="zoom">
                <button type="button" class="zoom-top" data-top aria-pressed="false">{{ __('site.model.top') }}</button>
                <button type="button" data-zoom-by="0.75" aria-label="{{ __('site.zoom_in') }}">+</button>
                <button type="button" data-zoom-by="1.33" aria-label="{{ __('site.zoom_out') }}">−</button>
            </div>
        </div>
    </div>
</section>
