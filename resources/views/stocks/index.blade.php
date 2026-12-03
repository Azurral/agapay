@php
    use App\Models\Intervention;
    use App\Models\InventoryItem;

    $cols = 'grid-cols-[1.4fr_1fr_160px_200px]';
    $titles = [Intervention::SOURCE_DA => 'DA programs', Intervention::SOURCE_LGU => 'LGU programs'];
@endphp
<x-layouts.app title="AVAILABLE STOCKS">
    {{-- Group, Dec 3: what is left of each program's goods, so a request goes to the office that has it. --}}
    @foreach ($sources as $source)
        <x-ui.card :title="$titles[$source]" :class="$loop->first ? '' : 'mt-[20px]'" data-stocks="{{ $source }}">
            @if ($loop->first)
                <p class="mt-[6px] text-[13px] text-arrow">What is left of each program's goods, from the deliveries and releases OMAG records under Inventory.</p>
            @endif
            <div class="mt-[14px] grid {{ $cols }} pl-[4px] text-[13px] font-medium text-muted" aria-hidden="true">
                <span>Program</span><span>Stock item</span><span class="text-right">Available</span><span class="pl-[24px]">State</span>
            </div>
            <div class="divider mt-[8px]"></div>
            @forelse ($programs->get($source, collect()) as $row)
                <div class="grid h-[45px] {{ $cols }} items-center pl-[4px] text-[14px] font-bold">
                    <span class="truncate pr-[12px]">{{ $row['program']->name }}</span>
                    <span class="truncate pr-[12px] text-arrow">{{ $row['item']?->name ?? 'Cash or service (no stock)' }}</span>
                    <span class="text-right tabular-nums">
                        @if ($row['item'])
                            {{ InventoryItem::quantity($row['balance']) }} {{ $row['item']->pluralUnit($row['balance']) }}
                        @else
                            —
                        @endif
                    </span>
                    <span class="pl-[24px]">
                        @if (! $row['item'])
                            <x-ui.status-chip tone="neutral">No stock kept</x-ui.status-chip>
                        @elseif ($row['balance'] <= 0)
                            <x-ui.status-chip tone="bad">Out of stock</x-ui.status-chip>
                        @elseif ($row['low'])
                            <x-ui.status-chip tone="bad">Low</x-ui.status-chip>
                        @else
                            <x-ui.status-chip tone="ok">Available</x-ui.status-chip>
                        @endif
                    </span>
                </div>
            @empty
                <p class="py-[14px] pl-[4px] text-[14px] font-bold">No active programs.</p>
            @endforelse
        </x-ui.card>
    @endforeach
</x-layouts.app>
