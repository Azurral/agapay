@props(['label', 'name', 'options', 'selected' => null, 'placeholder' => 'Select', 'error' => null])
{{-- A dropdown in the "Fill up" field style, for the RSBSA Enrollment Form's choices (blank = not answered). --}}
<x-beneficiary.form-field :label="$label" :name="$name" :error="$error">
    <select id="field-{{ $name }}" name="{{ $name }}" {{ $attributes->class([
        'h-[39px] w-full cursor-pointer appearance-none rounded-[15px] bg-brand-soft/10 px-[16px] text-[14px] font-medium text-ink outline-none',
        'ring-2 ring-bad' => $error,
    ]) }}>
        <option value="">{{ $placeholder }}</option>
        @foreach ($options as $value => $text)
            <option value="{{ $value }}" @selected((string) $selected === (string) $value)>{{ $text }}</option>
        @endforeach
    </select>
    <img src="{{ asset('images/figma/icons/arrow-down.svg') }}" alt="" class="pointer-events-none absolute top-[10.5px] right-[14px] size-[18px]">
</x-beneficiary.form-field>
