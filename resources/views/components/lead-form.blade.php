@props(['id', 'project' => null, 'unit' => null])

<form method="post" action="{{ route('leads.store') }}" class="lead-form" data-lead-form data-text="{{ json_encode(__('site.form')) }}" novalidate>
    @csrf
    <input type="hidden" name="project_id" value="{{ $project?->id }}">
    <input type="hidden" name="unit_id" value="{{ $unit?->id }}">
    <div class="trap" aria-hidden="true"><label>Website <input name="website" tabindex="-1" autocomplete="off"></label></div>
    @foreach (['name' => ['text', 'name'], 'phone' => ['tel', 'tel']] as $field => [$type, $autocomplete])
        <div class="field">
            <label for="{{ $id }}-{{ $field }}">{{ __('site.form.'.$field) }}</label>
            <input id="{{ $id }}-{{ $field }}" name="{{ $field }}" type="{{ $type }}" autocomplete="{{ $autocomplete }}" value="{{ old($field) }}" required
                   maxlength="{{ $field === 'name' ? 100 : 30 }}" aria-describedby="{{ $id }}-{{ $field }}-error" @if ($field === 'phone') placeholder="+998 90 123 45 67" @endif>
            <p class="error" id="{{ $id }}-{{ $field }}-error" data-error="{{ $field }}">@error($field){{ $message }}@enderror</p>
        </div>
    @endforeach
    <div class="field">
        <label for="{{ $id }}-message">{{ __('site.form.message') }} <small>{{ __('site.form.optional') }}</small></label>
        <textarea id="{{ $id }}-message" name="message" rows="2" maxlength="1000">{{ old('message') }}</textarea>
    </div>
    <button type="submit" class="button">{{ __('site.form.submit') }}</button>
    <p class="form-status" data-status-text role="status">@if (session('lead_sent')){{ __('site.form.sent') }}@endif</p>
</form>
