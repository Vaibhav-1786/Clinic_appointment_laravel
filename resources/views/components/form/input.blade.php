@props(['name', 'label', 'type' => 'text', 'autocomplete' => null, 'required' => false, 'value' => null, 'help' => null, 'bag' => 'default', 'inputmode' => null, 'maxlength' => null, 'icon' => null])
@php($id = $attributes->get('id', 'f_'.str_replace(['[', ']', '.'], '_', $name)))
@php($error = $errors->getBag($bag)->first($name))
@if ($icon)
{{-- Icon-led field (login screens): the label stays in the DOM for assistive tech and is shown as the placeholder text. --}}
<div class="mb-3">
    <div class="cc-field {{ $error ? 'has-error' : '' }}">
        <i class="bi {{ $icon }} cc-field-ico" aria-hidden="true"></i>
        <label for="{{ $id }}" class="visually-hidden">{{ $label }}@if($required) (required)@endif</label>
        <input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}"
               class="form-control @if($error) is-invalid @endif" placeholder="{{ $label }}{{ $required ? ' *' : '' }}"
               @if($type !== 'password') value="{{ old($name, $value) }}" @endif
               @if($autocomplete) autocomplete="{{ $autocomplete }}" @endif
               @if($inputmode) inputmode="{{ $inputmode }}" @endif
               @if($maxlength) maxlength="{{ $maxlength }}" @endif
               @required($required)
               @if($error) aria-invalid="true" aria-describedby="{{ $id }}_err" @elseif($help) aria-describedby="{{ $id }}_help" @endif>
    </div>
    @if($error)<div id="{{ $id }}_err" class="cc-field-error">{{ $error }}</div>
    @elseif($help)<div id="{{ $id }}_help" class="form-text">{{ $help }}</div>@endif
</div>
@else
<div class="mb-3">
    <label for="{{ $id }}" class="form-label">{{ $label }}@if($required) <span class="text-danger" aria-hidden="true">*</span><span class="visually-hidden">(required)</span>@endif</label>
    <input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}"
           class="form-control @if($error) is-invalid @endif"
           @if($type !== 'password') value="{{ old($name, $value) }}" @endif
           @if($autocomplete) autocomplete="{{ $autocomplete }}" @endif
           @if($inputmode) inputmode="{{ $inputmode }}" @endif
           @if($maxlength) maxlength="{{ $maxlength }}" @endif
           @required($required)
           @if($error) aria-invalid="true" aria-describedby="{{ $id }}_err" @elseif($help) aria-describedby="{{ $id }}_help" @endif>
    @if($error)<div id="{{ $id }}_err" class="invalid-feedback">{{ $error }}</div>
    @elseif($help)<div id="{{ $id }}_help" class="form-text">{{ $help }}</div>@endif
</div>
@endif
