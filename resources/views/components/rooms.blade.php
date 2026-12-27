@props(['rooms', 'project' => null])

<ul class="rooms">
    @foreach ($rooms as $row)
        <li>
            <a href="{{ route('units.index', array_filter(['project' => $project?->slug, 'rooms' => $row['rooms']])) }}">
                <span class="rooms-name">{{ __('site.rooms.item', ['rooms' => $row['rooms'].($row['rooms'] === 4 ? '+' : '')]) }}</span>
                <span>{{ __('site.rooms.'.($row['min_area'] === $row['max_area'] ? 'area_one' : 'area'), ['min' => Number::format($row['min_area'], locale: app()->getLocale()), 'max' => Number::format($row['max_area'], locale: app()->getLocale())]) }}</span>
                <span>{{ trans_choice('site.rooms.count', $row['count']) }}</span>
                <span class="rooms-price">{{ $row['price'] ? __('site.rooms.from', ['price' => $row['price']]) : __('site.rooms.on_request') }}</span>
            </a>
        </li>
    @endforeach
</ul>
