@php
    use App\Models\FarmerNeed;

    $input = 'h-[39px] w-full rounded-[15px] bg-brand-soft/10 px-[12px] text-[14px] font-medium text-ink outline-none';
@endphp
<x-layouts.app title="FARMER NEEDS SURVEY">
    @if (session('status'))
        <p class="flash rounded-[10px] border-[1.5px] border-ok bg-white px-[16px] py-[10px] text-[14px] font-bold" role="status" data-autohide>{{ session('status') }}</p>
    @endif

    {{-- Canva "OMAG > DA workflow": OMAG surveys the farmers' needs; the totals feed the yearly planning workshop. --}}
    <x-ui.card title="Farmer Needs Survey {{ $year }}">
        <x-slot:actions>
            <form method="GET" class="-mt-[6px] flex items-center gap-[10px]">
                <label class="text-[13px] font-bold">Year
                    <select name="year" onchange="this.form.submit()" class="ml-[6px] h-[34px] cursor-pointer rounded-[50px] border-[1.5px] border-brand-soft bg-white px-[12px] text-[13px] font-bold">
                        @foreach ($years as $option)
                            <option value="{{ $option }}" @selected($option === $year)>{{ $option }}</option>
                        @endforeach
                    </select>
                </label>
                @can('export.run')
                    <a href="{{ route('farmer-needs.export', ['year' => $year]) }}" class="border-gradient pill-button rounded-[50px] px-[14px] py-[6px] text-[13px] font-bold">Export as .xlsx</a>
                @endcan
            </form>
        </x-slot:actions>
        <p class="mt-[8px] text-[13px] text-arrow">What the farmers need, from OMAG's survey, walk-in requests and barangay meetings. The totals below are the input of the yearly planning workshop with DA and LGU.</p>

        <div class="mt-[14px] grid grid-cols-2 gap-[14px]">
            <section class="rounded-[16px] bg-[#f7f7f9] px-[18px] py-[14px] text-[14px]">
                <p class="font-bold">Most needed</p>
                <div class="mt-[8px] grid grid-cols-[1fr_80px_90px_90px] text-[12px] font-medium text-muted"><span>Need</span><span class="text-right">Entries</span><span class="text-right">Barangays</span><span class="text-right">Quantity</span></div>
                @forelse ($byNeed as $row)
                    <div class="grid grid-cols-[1fr_80px_90px_90px] border-t border-black/5 py-[5px] font-bold tabular-nums">
                        <span class="truncate pr-[8px]">{{ $row['need'] }}</span><span class="text-right">{{ $row['entries'] }}</span>
                        <span class="text-right">{{ $row['barangays'] }}</span><span class="text-right">{{ $row['quantity'] ? number_format($row['quantity']) : '—' }}</span>
                    </div>
                @empty
                    <p class="mt-[6px] text-arrow">No needs recorded for {{ $year }} yet.</p>
                @endforelse
            </section>
            <section class="rounded-[16px] bg-[#f7f7f9] px-[18px] py-[14px] text-[14px]">
                <p class="font-bold">By barangay</p>
                <div class="mt-[8px] grid grid-cols-[1fr_80px_1fr] text-[12px] font-medium text-muted"><span>Barangay</span><span class="text-right">Entries</span><span class="pl-[12px]">Top need</span></div>
                @forelse ($byBarangay as $row)
                    <div class="grid grid-cols-[1fr_80px_1fr] border-t border-black/5 py-[5px] font-bold">
                        <span>{{ $row['barangay'] }}</span><span class="text-right tabular-nums">{{ $row['entries'] }}</span><span class="truncate pl-[12px]">{{ $row['top'] }}</span>
                    </div>
                @empty
                    <p class="mt-[6px] text-arrow">—</p>
                @endforelse
            </section>
        </div>
    </x-ui.card>

    @can('needs.manage')
        <x-ui.card title="Record a need">
            <form method="POST" action="{{ route('farmer-needs.store') }}" class="mt-[12px] grid grid-cols-4 gap-x-[16px] gap-y-[10px] text-[13px] font-bold">
                @csrf
                <label>Year<input name="year" type="number" value="{{ old('year', $year) }}" class="{{ $input }}" required></label>
                <label>Date of survey<input name="surveyed_on" type="date" value="{{ old('surveyed_on', today()->toDateString()) }}" class="{{ $input }}" required></label>
                <label>Barangay
                    <select name="barangay_id" class="{{ $input }}" required>
                        <option value="">Choose</option>
                        @foreach ($barangays as $id => $name)<option value="{{ $id }}" @selected((string) old('barangay_id') === (string) $id)>{{ $name }}</option>@endforeach
                    </select>
                </label>
                <label>Source
                    <select name="source" class="{{ $input }}">
                        @foreach (FarmerNeed::SOURCES as $value => $text)<option value="{{ $value }}" @selected(old('source', 'survey') === $value)>{{ $text }}</option>@endforeach
                    </select>
                </label>
                <label>Program needed
                    <select name="intervention_id" class="{{ $input }}">
                        <option value="">Other (write it)</option>
                        @foreach ($interventions as $program)<option value="{{ $program->id }}" @selected((string) old('intervention_id') === (string) $program->id)>{{ $program->sourcedName() }}</option>@endforeach
                    </select>
                </label>
                <label>Or what they need<input name="need" value="{{ old('need') }}" maxlength="255" placeholder="e.g. Hand tractor, irrigation" class="{{ $input }}"></label>
                <label>Quantity<input name="quantity" type="number" step="0.01" min="0" value="{{ old('quantity') }}" placeholder="e.g. 20" class="{{ $input }}"></label>
                <label>Crop
                    <select name="crop" class="{{ $input }}"><option value="">—</option>@foreach ($crops as $crop)<option @selected(old('crop') === $crop)>{{ $crop }}</option>@endforeach</select>
                </label>
                <label class="col-span-3">Notes<input name="notes" value="{{ old('notes') }}" maxlength="500" placeholder="e.g. 12 households in Sitio Fang-orao" class="{{ $input }}"></label>
                <div class="flex items-end"><button type="submit" class="bg-brand-button gradient-button h-[39px] w-full rounded-[50px] text-[14px] font-bold text-white">Record need</button></div>
                @if ($errors->any())
                    <p class="col-span-4 text-[12px] font-semibold text-danger">{{ $errors->first() }}</p>
                @endif
            </form>
        </x-ui.card>
    @endcan

    <x-ui.card title="Entries">
        <div class="mt-[12px] grid grid-cols-[100px_140px_1.3fr_1fr_80px_130px_1fr_80px] pl-[4px] text-[13px] font-medium text-muted" aria-hidden="true">
            <span>Date</span><span>Barangay</span><span>Need</span><span>Farmer</span><span class="text-right">Qty</span><span class="pl-[12px]">Source</span><span>Notes</span><span></span>
        </div>
        <div class="divider mt-[8px]"></div>
        @forelse ($needs as $need)
            <div class="grid min-h-[42px] grid-cols-[100px_140px_1.3fr_1fr_80px_130px_1fr_80px] items-center pl-[4px] text-[14px] font-bold">
                <span>{{ $need->surveyed_on->format('M j') }}</span>
                <span class="truncate">{{ $need->barangay?->name }}</span>
                <span class="truncate pr-[8px]">{{ $need->intervention?->sourcedName() ?? $need->need }}</span>
                <span class="truncate pr-[8px]">{{ $need->beneficiary?->fullName() ?? '—' }}</span>
                <span class="text-right tabular-nums">{{ $need->quantity === null ? '—' : rtrim(rtrim((string) $need->quantity, '0'), '.') }}</span>
                <span class="pl-[12px]">{{ FarmerNeed::SOURCES[$need->source] ?? $need->source }}</span>
                <span class="truncate text-[13px] font-medium text-arrow">{{ $need->notes }}</span>
                @can('needs.manage')
                    <form method="POST" action="{{ route('farmer-needs.destroy', $need) }}">
                        @csrf @method('DELETE')
                        <button type="submit" class="text-[12px] font-bold text-danger hover:underline">Remove</button>
                    </form>
                @endcan
            </div>
        @empty
            <p class="py-[14px] pl-[4px] text-[14px] font-bold">No needs recorded for {{ $year }} yet.</p>
        @endforelse
    </x-ui.card>
</x-layouts.app>
