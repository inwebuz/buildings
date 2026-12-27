@extends('layouts.app')

@php
    $address = config('site.address')[app()->getLocale()] ?? null;
    $phone = config('site.phone');
    $email = config('site.email');
@endphp

@section('title', __('site.nav.contacts').' — '.config('app.name'))
@section('description', __('site.contacts.text'))

@section('content')
    <section class="wrap contacts">
        <h1 data-split>{{ __('site.nav.contacts') }}</h1>
        <p class="lede">{{ __('site.contacts.text') }}</p>
        <div class="contacts-grid">
            @if ($phone || $email || $address)
                <div>
                    <h2>{{ __('site.contacts.office') }}</h2>
                    <address>
                        @if ($phone)
                            <a class="big-phone" href="tel:{{ preg_replace('/[^+\d]/', '', $phone) }}">{{ $phone }}</a>
                        @endif
                        @if ($email)
                            <a class="link" href="mailto:{{ $email }}">{{ $email }}</a>
                        @endif
                        @if ($address)
                            <span>{{ $address }}</span>
                        @endif
                    </address>
                </div>
            @endif
            @if ($projects->isNotEmpty())
                <div>
                    <h2>{{ __('site.projects.title') }}</h2>
                    <ul class="contacts-projects">
                        @foreach ($projects as $project)
                            <li>
                                <a class="contacts-name" href="{{ route('projects.show', $project->slug) }}">{{ $project->name }}</a>
                                @if ($project->address)
                                    <span>{{ $project->address }}</span>
                                @endif
                                <x-map-link :project="$project" />
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>
    </section>

    <x-lead-section />
@endsection
