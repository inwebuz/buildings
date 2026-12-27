@props(['photos'])

<section class="wrap section apartment-photos" aria-labelledby="photos-title">
    <h2 id="photos-title" data-split>{{ __('site.views.title') }}</h2>
    <p class="lede">{{ __('site.views.text') }}</p>
    <ul data-photos>
        @foreach ($photos as $photo)
            @php $name = __('site.views.'.$photo['kind']); @endphp
            <li>
                <a href="{{ $photo['url'] }}" data-photo>
                    <img src="{{ $photo['small'] }}" srcset="{{ $photo['small'] }} 960w, {{ $photo['url'] }} 1920w" sizes="(max-width: 900px) 100vw, 60vw" width="1920" height="1200" loading="lazy" alt="{{ __('site.photos.alt', ['room' => $name]) }}">
                    <span>{{ $name }}</span>
                </a>
            </li>
        @endforeach
    </ul>
</section>
