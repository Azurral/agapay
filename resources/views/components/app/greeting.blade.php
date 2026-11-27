@php($user = auth()->user())
{{-- Who is signed in and for which office: the next steps are in the To-do list on Home and in the menu. --}}
<div>
    <h1 class="text-[32px] font-bold leading-[42px]">Hello, {{ $user->greetingName() }}</h1>
    <p class="text-[20px] font-bold leading-[28px]">
        <span class="text-gradient-heading">{{ $user->officeLabel() }}</span>
    </p>
</div>
