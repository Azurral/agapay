<x-layouts.app title="CLAIMING CALENDAR">
    @php
        $start = $month->startOfMonth()->startOfWeek(\Carbon\CarbonInterface::SUNDAY);
        $end = $month->endOfMonth()->endOfWeek(\Carbon\CarbonInterface::SATURDAY);
        $today = now()->toDateString();
        $canSchedule = auth()->user()->can('cycles.manage');
    @endphp
    <x-intervention.flash />
    <div x-data="{ date: @js(old('schedule_date', '')), pick(day) { this.date = day; $dispatch('open-modal', 'schedule-claiming'); } }">
    <x-ui.card title="Claiming Calendar">
        <x-slot:actions>
            <div class="flex items-center gap-[10px] text-[14px] font-bold">
                @if ($canSchedule)
                    {{-- OMAG schedules the claiming days here (group, Dec 3). --}}
                    <button type="button" @click="pick('')" data-schedule-claiming
                            class="mr-[14px] flex h-[34px] items-center rounded-[8px] bg-brand-soft px-[16px] text-white transition-colors hover:bg-brand-deep">+ Schedule Claiming</button>
                @endif
                <a href="{{ route('claiming.index', ['month' => $month->subMonth()->format('Y-m')]) }}" class="border-gradient pill-button rounded-full px-[14px] py-[4px]" aria-label="Previous month">&larr;</a>
                <span class="w-[150px] text-center">{{ $month->format('F Y') }}</span>
                <a href="{{ route('claiming.index', ['month' => $month->addMonth()->format('Y-m')]) }}" class="border-gradient pill-button rounded-full px-[14px] py-[4px]" aria-label="Next month">&rarr;</a>
            </div>
        </x-slot:actions>
        <p class="mt-[8px] text-[13px] text-arrow">The days farmers come to claim their programs. Open a claiming day to print the acknowledgment sheets, upload the signed copies, and verify the records left unclaimed.@if ($canSchedule) Press + on a day to schedule claiming on it.@endif</p>

        <div class="mt-[12px] grid grid-cols-7 gap-[6px] text-[12px]">
            @foreach (['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $dow)
                <div class="text-center font-bold text-arrow">{{ $dow }}</div>
            @endforeach
            @for ($day = $start; $day->lte($end); $day = $day->addDay())
                @php($key = $day->toDateString())
                <div @class(['min-h-[92px] rounded-[12px] border-[1.5px] p-[6px]',
                             'border-black/5 bg-[#f7f7f9]' => $day->month === $month->month,
                             'border-transparent opacity-40' => $day->month !== $month->month,
                             'border-brand-soft!' => $key === $today])>
                    <div class="flex items-center justify-between">
                        @if ($canSchedule)
                            <button type="button" @click="pick(@js($key))" class="hover-tint flex size-[20px] items-center justify-center rounded-full font-bold text-arrow"
                                    aria-label="Schedule claiming on {{ $day->format('F j, Y') }}" title="Schedule claiming on this day">+</button>
                        @else
                            <span></span>
                        @endif
                        <p class="font-bold {{ $key === $today ? 'text-brand' : '' }}">{{ $day->day }}</p>
                    </div>
                    @foreach ($days[$key] ?? [] as $cycle)
                        <a href="{{ route('claiming.show', $cycle) }}" title="{{ $cycle->label }}{{ $cycle->venue ? ' · '.$cycle->venue : '' }}"
                           class="chart-claimed mt-[4px] block truncate rounded-[6px] px-[6px] py-[2px] font-bold text-white hover:opacity-90">
                            {{ $cycle->code }} claiming
                        </a>
                    @endforeach
                </div>
            @endfor
        </div>
    </x-ui.card>

    <x-ui.card title="Claiming Dates" class="mt-[20px]">
        <div class="divider mt-[12px]"></div>
        @forelse ($cycles as $cycle)
            <a href="{{ route('claiming.show', $cycle) }}" class="hover-tint -mx-[8px] grid grid-cols-[110px_260px_220px_1fr_130px] items-center rounded-[10px] px-[8px] py-[10px] text-[14px]">
                <span class="font-bold">{{ $cycle->code }}</span>
                <span>{{ $cycle->label }}</span>
                <span>{{ $cycle->claimingLabel() }}</span>
                <span class="truncate text-arrow">{{ $cycle->venue }}</span>
                <span class="text-right font-bold {{ $cycle->claimingEnded() ? 'text-arrow' : 'text-brand' }}">{{ $cycle->claimingEnded() ? 'Claiming over' : 'Upcoming / open' }}</span>
            </a>
        @empty
            <p class="py-[12px] text-[14px] font-bold">No distribution cycle has a schedule date yet.</p>
        @endforelse
    </x-ui.card>

    @if ($canSchedule)
        <x-ui.modal name="schedule-claiming" title="Schedule Claiming" :open="$errors->any()" width="700">
            <form method="POST" action="{{ route('claiming.schedule') }}" class="flex flex-col gap-[12px]" data-schedule-form>
                @csrf
                <div>
                    <label @class(['flex h-[44px] items-center rounded-[10px] border bg-white px-[16px] text-[14px] font-bold', 'border-field' => ! $errors->has('cycle_id'), 'border-bad' => $errors->has('cycle_id')])>
                        <span class="shrink-0">Cycle:</span>
                        <select name="cycle_id" class="ml-[6px] h-full min-w-0 flex-1 cursor-pointer bg-transparent font-bold outline-none">
                            <option value="">New cycle for the quarter of the date</option>
                            @foreach ($schedulable as $option)
                                <option value="{{ $option->id }}" @selected((string) old('cycle_id') === (string) $option->id)>
                                    {{ $option->code }} · {{ $option->label }} · {{ $option->schedule_date ? $option->claimingLabel() : 'not scheduled yet' }}
                                </option>
                            @endforeach
                        </select>
                    </label>
                    @error('cycle_id')<p class="mt-[4px] pl-[4px] text-[12px] font-semibold text-danger">{{ $message }}</p>@enderror
                </div>
                <div class="grid grid-cols-2 gap-[12px]">
                    <x-ui.inline-field label="First Claiming Day" name="schedule_date" type="date" required x-model="date" :error="$errors->first('schedule_date')" />
                    <x-ui.inline-field label="Last Claiming Day" name="claim_end_date" type="date" :value="old('claim_end_date')" x-bind:min="date" :error="$errors->first('claim_end_date')" />
                    <div class="col-span-2">
                        <x-ui.inline-field label="Venue" name="venue" maxlength="255" placeholder="e.g. Bontoc Municipal Gym" :value="old('venue')" :error="$errors->first('venue')" />
                    </div>
                </div>
                <p class="text-[12px] text-arrow">Leave the last day empty for a one-day claiming. The farmers' records in that cycle are claimed on these days.</p>
                <button type="submit" class="bg-brand-bar gradient-button mt-[8px] h-[44px] rounded-[50px] text-[18px] font-bold text-white">Save Schedule</button>
            </form>
        </x-ui.modal>
    @endif
    </div>
</x-layouts.app>
