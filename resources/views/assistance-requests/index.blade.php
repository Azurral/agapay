@php($cols = 'grid-cols-[110px_1.3fr_130px_1.4fr_1fr_190px_90px]')
<x-layouts.app title="REQUESTS">
    {{-- Requests between offices (panel, Dec 4): first what waits for this account's office, then every request. --}}
    <x-ui.card title="Requests">
        <x-slot:actions>
            <div class="-mt-[6px] flex gap-[8px] text-[13px] font-bold">
                <a href="{{ route('assistance-requests.index') }}" @class(['rounded-[50px] px-[14px] py-[6px]', 'bg-brand text-white' => ! $all, 'border-[1.5px] border-brand-soft' => $all])>Waiting for my office ({{ $mineCount }})</a>
                <a href="{{ route('assistance-requests.index', ['show' => 'all']) }}" @class(['rounded-[50px] px-[14px] py-[6px]', 'bg-brand text-white' => $all, 'border-[1.5px] border-brand-soft' => ! $all])>All requests</a>
            </div>
        </x-slot:actions>
        <div class="mt-[14px] grid {{ $cols }} pl-[4px] text-[13px] font-medium text-muted" aria-hidden="true">
            <span>Filed</span><span>Farmer</span><span>Barangay</span><span>Program</span><span>Crisis</span><span class="text-center">Where it is</span><span></span>
        </div>
        <div class="divider mt-[8px]"></div>
        @forelse ($requests as $item)
            <div class="grid min-h-[48px] {{ $cols }} items-center pl-[4px] text-[14px] font-bold">
                <span>{{ $item->created_at->format('M j, Y') }}</span>
                <span class="truncate pr-[12px]">{{ $item->beneficiary->fullName() }}</span>
                <span class="truncate pr-[12px]">{{ $item->beneficiary->barangay?->name }}</span>
                <span class="truncate pr-[12px]">{{ $item->intervention->sourcedName() }}</span>
                <span class="truncate pr-[12px]">{{ $item->disaster?->name ?? '—' }}</span>
                <x-ui.status-chip :tone="$item->statusTone()" :pulse="$item->isPending()" class="!w-[180px] justify-self-center">{{ $item->statusLabel() }}</x-ui.status-chip>
                <a href="{{ route('assistance-requests.show', $item) }}" class="text-center text-brand hover:underline">Open &rsaquo;</a>
            </div>
        @empty
            <p class="py-[14px] pl-[4px] text-[14px] font-bold">{{ $all ? 'No requests yet.' : 'Nothing is waiting for your office.' }}</p>
        @endforelse
    </x-ui.card>
</x-layouts.app>
