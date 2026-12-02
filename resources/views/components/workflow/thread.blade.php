@props(['messages', 'action'])
{{-- Messages between the offices on this request or receipt (e.g. APCO: "RSBSA No. missing"). --}}
<div class="flex flex-col gap-[8px] text-[13px]">
    {{-- Fixed-height scroll area; opens scrolled to the newest message. --}}
    <div x-data x-init="$el.scrollTop = $el.scrollHeight"
         class="flex h-[280px] flex-col gap-[8px] overflow-y-auto pr-[4px]">
    @forelse ($messages as $message)
        <div @class(['max-w-[80%] rounded-[12px] px-[12px] py-[8px]',
            'self-end bg-tint' => $message->user_id === auth()->id(),
            'self-start bg-[#f7f7f9]' => $message->user_id !== auth()->id()])>
            <p class="text-[11px] font-bold text-muted">{{ strtoupper($message->office) }} &middot; {{ $message->user?->username ?? 'unknown' }} &middot; {{ $message->created_at->format('M j, g:i A') }}</p>
            <p class="whitespace-pre-line">{{ $message->body }}</p>
        </div>
    @empty
        <p class="text-muted">No messages yet.</p>
    @endforelse
    </div>
    @can('messages.post')
        <form method="POST" action="{{ $action }}" class="mt-[4px] flex gap-[8px]">
            @csrf
            <input name="body" maxlength="2000" required placeholder="Write a message to the other offices…" aria-label="Message"
                   class="h-[38px] min-w-0 flex-1 rounded-[50px] border-[1.5px] border-black/15 px-[14px] text-[13px] outline-none focus:border-brand-soft">
            <button type="submit" class="bg-brand-button gradient-button h-[38px] rounded-[50px] px-[18px] text-[13px] font-bold text-white">Send</button>
        </form>
        @error('body', 'workflow') <p class="text-[12px] font-bold text-danger">{{ $message }}</p> @enderror
    @endcan
</div>
