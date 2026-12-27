@props(['photos'])

<section class="wrap section apartment-photos" aria-labelledby="photos-title">
    <h2 id="photos-title" data-split>{{ __('site.photos.title') }}</h2>
    <p class="lede">{{ __('site.photos.text') }}</p>
    <ul data-photos>
        @foreach ($photos as $photo)
            @php $name = __('catalog.room.'.$photo['kind']); @endphp
            <li>
                <a href="{{ $photo['url'] }}" data-photo>
                    <img src="{{ $photo['small'] }}" srcset="{{ $photo['small'] }} 800w, {{ $photo['url'] }} 1600w" sizes="(max-width: 900px) 100vw, 60vw" width="1600" height="1067" loading="lazy" alt="{{ __('site.photos.alt', ['room' => $name]) }}">
                    <span>{{ $name }}</span>
                </a>
            </li>
        @endforeach
    </ul>
</section>
