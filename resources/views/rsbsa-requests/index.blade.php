@php($cols = 'grid-cols-[110px_1.4fr_140px_1fr_190px_90px]')
<x-layouts.app title="RSBSA NO. REQUESTS">
    {{-- RSBSA number requests (Canva "Users"): OMAG asks → APCO screens → DA assigns the number. --}}
    <x-ui.card title="RSBSA No. Requests">
        <x-slot:actions>
            <div class="-mt-[6px] flex gap-[8px] text-[13px] font-bold">
                <a href="{{ route('rsbsa-requests.index') }}" @class(['rounded-[50px] px-[14px] py-[6px]', 'bg-brand text-white' => ! $all, 'border-[1.5px] border-brand-soft' => $all])>Waiting for my office ({{ $mineCount }})</a>
                <a href="{{ route('rsbsa-requests.index', ['show' => 'all']) }}" @class(['rounded-[50px] px-[14px] py-[6px]', 'bg-brand text-white' => $all, 'border-[1.5px] border-brand-soft' => ! $all])>All requests</a>
            </div>
        </x-slot:actions>
        <p class="mt-[8px] text-[13px] text-arrow">For a farmer without an RSBSA number: open the farmer's profile and press <b>Request RSBSA No.</b> APCO screens the request, then DA assigns the number, which is written on the profile.</p>
        <div class="mt-[12px] grid {{ $cols }} pl-[4px] text-[13px] font-medium text-muted" aria-hidden="true">
            <span>Asked</span><span>Farmer</span><span>Barangay</span><span>RSBSA No.</span><span class="text-center">Where it is</span><span></span>
        </div>
        <div class="divider mt-[8px]"></div>
        @forelse ($requests as $item)
            <div class="grid min-h-[48px] {{ $cols }} items-center pl-[4px] text-[14px] font-bold">
                <span>{{ $item->created_at->format('M j, Y') }}</span>
                <span class="truncate pr-[12px]">{{ $item->beneficiary->fullName() }}</span>
                <span class="truncate pr-[12px]">{{ $item->beneficiary->barangay?->name }}</span>
                <span>{{ $item->assigned_number ?? '—' }}</span>
                <x-ui.status-chip :tone="$item->statusTone()" :pulse="$item->isOpen()" class="!w-[180px] justify-self-center">{{ $item->statusLabel() }}</x-ui.status-chip>
                <a href="{{ route('rsbsa-requests.show', $item) }}" class="text-center text-brand hover:underline">Open &rsaquo;</a>
            </div>
        @empty
            <p class="py-[14px] pl-[4px] text-[14px] font-bold">{{ $all ? 'No RSBSA number requests yet.' : 'Nothing is waiting for your office.' }}</p>
        @endforelse
    </x-ui.card>
</x-layouts.app>
