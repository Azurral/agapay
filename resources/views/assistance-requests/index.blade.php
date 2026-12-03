@php($cols = 'grid-cols-[110px_1.3fr_130px_1.4fr_1fr_190px_90px]')
<x-layouts.app title="REQUESTS">
    {{-- Requests between offices (panel, Dec 4): first what waits for this account's office, then every request. --}}
    @if ($overview->isNotEmpty())
        {{-- Group, Dec 3: the total of requests and of each intervention asked for, before OMAG sends them to LGU or DA. --}}
        @php($sources = $programs->pluck('source', 'id'))
        @php($fmt = fn ($n) => rtrim(rtrim(number_format($n, 2, '.', ','), '0'), '.'))
        <x-ui.card title="Overview before sending" class="mb-[20px]" data-request-overview>
            <p class="mt-[6px] text-[14px]">
                <span class="font-bold">{{ $overview->sum('count') }}</span> {{ Str::plural('request', $overview->sum('count')) }} waiting to be sent
                ({{ $overview->count() }} {{ Str::plural('intervention', $overview->count()) }} asked for) &middot; {{ $total }} {{ Str::plural('request', $total) }} in all.
                Choose the program for each: an LGU program goes to LGU, a DA program to DA.
            </p>
            @if ($errors->workflow->has('send'))
                <div class="mt-[10px] rounded-[10px] border-[1.5px] border-danger px-[14px] py-[10px] text-[13px] font-bold text-danger" role="alert">
                    @foreach ($errors->workflow->get('send') as $problem)<p>{{ $problem }}</p>@endforeach
                </div>
            @endif
            <div class="mt-[14px] grid grid-cols-[1.4fr_100px_120px_2.2fr] pl-[4px] text-[13px] font-medium text-muted" aria-hidden="true">
                <span>Asked for</span><span class="text-center">Requests</span><span class="text-center">Total quantity</span><span>Send to</span>
            </div>
            <div class="divider mt-[8px]"></div>
            @foreach ($overview as $group)
                <form method="POST" action="{{ route('assistance-requests.send-group') }}" data-overview-row
                      class="grid min-h-[54px] grid-cols-[1.4fr_100px_120px_2.2fr] items-center pl-[4px] text-[14px] font-bold"
                      x-data="{ program: @js((string) ($group['program'] ?? '')), sources: @js($sources) }">
                    @csrf
                    <input type="hidden" name="item" value="{{ $group['item'] }}">
                    <span class="truncate pr-[12px]">{{ $group['item'] }}</span>
                    <span class="text-center">{{ $group['count'] }}</span>
                    <span class="text-center">{{ $group['quantity'] > 0 ? $fmt($group['quantity']) : '—' }}</span>
                    <span class="flex gap-[8px] py-[6px]">
                        <select name="intervention_id" x-model="program" required aria-label="Program for {{ $group['item'] }}"
                                class="h-[38px] min-w-0 flex-1 cursor-pointer rounded-[10px] border-[1.5px] border-brand-soft bg-white px-[10px] text-[13px] font-bold">
                            <option value="">Choose the program</option>
                            @foreach ($programs->groupBy('source') as $source => $list)
                                <optgroup label="{{ $source === 'lgu' ? 'LGU programs' : 'DA programs' }}">
                                    @foreach ($list as $program)
                                        <option value="{{ $program->id }}" @selected($group['program'] === $program->id)>{{ $program->name }}</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                        <button type="submit" :disabled="program === ''" class="h-[38px] shrink-0 rounded-[50px] bg-brand px-[16px] text-[13px] font-bold text-white disabled:opacity-50"
                                x-text="(sources[program] === 'da' ? 'Send all to DA' : (sources[program] === 'lgu' ? 'Send all to LGU' : 'Send all'))">Send all</button>
                    </span>
                </form>
            @endforeach
        </x-ui.card>
    @endif
    <x-ui.card title="Requests">
        <x-slot:actions>
            <div class="-mt-[6px] flex gap-[8px] text-[13px] font-bold">
                <a href="{{ route('assistance-requests.index') }}" @class(['rounded-[50px] px-[14px] py-[6px]', 'bg-brand text-white' => ! $all, 'border-[1.5px] border-brand-soft' => $all])>Waiting for my office ({{ $mineCount }})</a>
                <a href="{{ route('assistance-requests.index', ['show' => 'all']) }}" @class(['rounded-[50px] px-[14px] py-[6px]', 'bg-brand text-white' => $all, 'border-[1.5px] border-brand-soft' => ! $all])>All requests</a>
            </div>
        </x-slot:actions>
        <div class="mt-[14px] grid {{ $cols }} pl-[4px] text-[13px] font-medium text-muted" aria-hidden="true">
            <span>Filed</span><span>Farmer</span><span>Barangay</span><span>Asked for</span><span>Organization</span><span class="text-center">Where it is</span><span></span>
        </div>
        <div class="divider mt-[8px]"></div>
        @forelse ($requests as $item)
            <div class="grid min-h-[48px] {{ $cols }} items-center pl-[4px] text-[14px] font-bold">
                <span>{{ $item->created_at->format('M j, Y') }}</span>
                <span class="truncate pr-[12px]">{{ $item->beneficiary->fullName() }}</span>
                <span class="truncate pr-[12px]">{{ $item->beneficiary->barangay?->name }}</span>
                <span class="truncate pr-[12px]">{{ $item->itemName() }}</span>
                <span class="truncate pr-[12px]">{{ $item->organization ?? '—' }}</span>
                <x-ui.status-chip :tone="$item->statusTone()" :pulse="$item->isPending()" class="!w-[180px] justify-self-center">{{ $item->statusLabel() }}</x-ui.status-chip>
                <a href="{{ route('assistance-requests.show', $item) }}" class="text-center text-brand hover:underline">Open &rsaquo;</a>
            </div>
        @empty
            <p class="py-[14px] pl-[4px] text-[14px] font-bold">{{ $all ? 'No requests yet.' : 'Nothing is waiting for your office.' }}</p>
        @endforelse
    </x-ui.card>
</x-layouts.app>
