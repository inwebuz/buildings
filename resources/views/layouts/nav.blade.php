@foreach ([
    'projects' => route('home').'#projects',
    'apartments' => route('units.index'),
    'steps' => route('home').'#steps',
    'contacts' => route('contacts'),
] as $key => $url)
    <a href="{{ $url }}" @if (url()->current() === $url) aria-current="page" @endif>{{ __('site.nav.'.$key) }}</a>
@endforeach
<a href="#lead">{{ __('site.hero.request') }}</a>
