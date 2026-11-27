@php
    $user = auth()->user();
    $unread = $user->unreadNotifications()->count();
    $latest = $user->notifications()->latest()->limit(8)->get();
@endphp
{{-- Notifications (Canva "ALL"): an office is told when a request or receipt reaches its turn, or gets a message. --}}
<div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
    <button type="button" @click="open = ! open" :aria-expanded="open.toString()" aria-haspopup="true"
            aria-label="Notifications{{ $unread ? " ($unread unread)" : '' }}"
            class="relative flex size-[44px] items-center justify-center rounded-full transition-colors hover:bg-tint focus-visible:outline-2 focus-visible:outline-brand-soft">
        <svg class="size-[24px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9" /><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0" />
        </svg>
        @if ($unread)
            <span class="absolute top-[4px] right-[3px] flex min-w-[18px] items-center justify-center rounded-full bg-danger px-[4px] text-[11px] font-bold leading-[18px] text-white" data-bell-count>{{ $unread > 9 ? '9+' : $unread }}</span>
        @endif
    </button>
    <div x-show="open" x-cloak x-transition.opacity
         class="absolute top-[50px] right-0 z-50 w-[380px] rounded-[14px] border border-black/10 bg-white p-[10px] text-left shadow-lg">
        <div class="flex items-center justify-between px-[6px] pb-[6px]">
            <p class="text-[14px] font-bold">Notifications</p>
            @if ($unread)
                <form method="POST" action="{{ route('notifications.read-all') }}">
                    @csrf
                    <button type="submit" class="text-[12px] font-bold text-brand hover:underline">Mark all read</button>
                </form>
            @endif
        </div>
        <ul class="flex max-h-[420px] flex-col gap-[2px] overflow-y-auto">
            @forelse ($latest as $note)
                <li>
                    <a href="{{ route('notifications.open', $note->id) }}"
                       @class(['block rounded-[10px] px-[10px] py-[8px] text-[13px] hover:bg-tint', 'bg-tint/60' => $note->read_at === null])>
                        <p class="flex items-center gap-[6px] font-bold">
                            @if ($note->read_at === null)<span class="size-[7px] shrink-0 rounded-full bg-brand" aria-label="unread"></span>@endif
                            <span class="truncate">{{ $note->data['title'] ?? 'AGAPAY' }}</span>
                        </p>
                        <p class="text-arrow">{{ $note->data['body'] ?? '' }}</p>
                        <p class="text-[11px] text-muted">{{ $note->created_at->diffForHumans() }}</p>
                    </a>
                </li>
            @empty
                <li class="px-[10px] py-[8px] text-[13px] text-muted">No notifications yet.</li>
            @endforelse
        </ul>
    </div>
</div>
