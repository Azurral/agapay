@props(['steps'])
{{-- Every step taken: office, who, when, and the note (the request's or receipt's history). --}}
<ol class="flex flex-col gap-[8px] text-[13px]">
    @forelse ($steps as $step)
        <li class="flex gap-[10px]">
            <span class="mt-[5px] size-[8px] shrink-0 rounded-full bg-brand"></span>
            <div>
                <p><b>{{ $step->label }}</b> <span class="text-muted">&middot; {{ strtoupper($step->office) }} &middot; {{ $step->user?->username ?? 'unknown' }} &middot; {{ $step->created_at->format('M j, Y g:i A') }}</span></p>
                @if ($step->note)
                    <p class="text-arrow">&ldquo;{{ $step->note }}&rdquo;</p>
                @endif
            </div>
        </li>
    @empty
        <li class="text-muted">No steps yet.</li>
    @endforelse
</ol>
