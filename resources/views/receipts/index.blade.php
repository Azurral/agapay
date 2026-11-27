@php($cols = 'grid-cols-[120px_1.6fr_170px_1.4fr_90px]')
<x-layouts.app title="ACKNOWLEDGMENT RECEIPTS">
    {{-- Each program's AR per claiming cycle and where it is: farmers → OMAG → APCO (DA) → DA or LGU (panel, Dec 4). --}}
    <x-ui.card title="Acknowledgment Receipts">
        <x-slot:actions>
            <div class="-mt-[6px] flex gap-[8px] text-[13px] font-bold">
                <a href="{{ route('receipts.index') }}" @class(['rounded-[50px] px-[14px] py-[6px]', 'bg-brand text-white' => ! $all, 'border-[1.5px] border-brand-soft' => $all])>Waiting for my office ({{ $mineCount }})</a>
                <a href="{{ route('receipts.index', ['show' => 'all']) }}" @class(['rounded-[50px] px-[14px] py-[6px]', 'bg-brand text-white' => $all, 'border-[1.5px] border-brand-soft' => ! $all])>All receipts</a>
            </div>
        </x-slot:actions>
        <p class="mt-[8px] text-[13px] text-arrow">After the claiming day the farmers' signed sheet is uploaded; then OMAG signs, APCO signs (DA programs), and DA or LGU receives the AR.</p>
        <div class="mt-[12px] grid {{ $cols }} pl-[4px] text-[13px] font-medium text-muted" aria-hidden="true">
            <span>Cycle</span><span>Program</span><span>Claiming date</span><span>Where it is</span><span></span>
        </div>
        <div class="divider mt-[8px]"></div>
        @forelse ($receipts as $receipt)
            <div class="grid min-h-[48px] {{ $cols }} items-center pl-[4px] text-[14px] font-bold">
                <span>{{ $receipt->cycle?->code }}</span>
                <span class="truncate pr-[12px]">{{ $receipt->intervention?->sourcedName() }}</span>
                <span>{{ $receipt->cycle?->schedule_date?->format('M j, Y') ?? '—' }}</span>
                <span class="truncate pr-[12px] text-[13px]">{{ \App\Models\AcknowledgmentReceipt::STAGES[$receipt->stage()] }}</span>
                <a href="{{ route('receipts.show', $receipt) }}" class="text-center text-brand hover:underline">Open &rsaquo;</a>
            </div>
        @empty
            <p class="py-[14px] pl-[4px] text-[14px] font-bold">{{ $all ? 'No receipts yet.' : 'Nothing is waiting for your office.' }}</p>
        @endforelse
    </x-ui.card>
</x-layouts.app>
