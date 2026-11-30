<x-layouts.app title="INTERVENTIONS">
    {{-- Programs offered per department (panel: the old cards only linked to the lists already in the side menu). --}}
    <x-ui.card title="Programs Offered per Department" />

    <div class="mt-[8px] grid grid-cols-2 items-start gap-[23px]">
        @foreach ([
            [\App\Models\Intervention::SOURCE_DA, 'Department of Agriculture [DA]', 'National'],
            [\App\Models\Intervention::SOURCE_LGU, 'Local Government Unit [LGU]', 'Municipal'],
        ] as [$source, $title, $scope])
            @php($offered = $programs->get($source, collect()))
            <section class="bg-brand-card rounded-[15px] p-[13px] text-white" aria-label="{{ $title }}">
                <div class="flex items-baseline justify-between gap-[10px]">
                    <div>
                        <h2 class="text-[16px] font-bold leading-[20px]">{{ $title }}</h2>
                        <p class="text-[12px] leading-[16px]">{{ $scope }}</p>
                    </div>
                    <p class="text-[12px] font-bold">{{ $offered->count() }} {{ \Illuminate\Support\Str::plural('program', $offered->count()) }}</p>
                </div>
                <ul class="mt-[10px] flex flex-col gap-[6px]">
                    @forelse ($offered as $program)
                        <li class="flex items-center justify-between gap-[10px] rounded-[10px] bg-white px-[12px] py-[8px] text-ink">
                            <span class="text-[14px] font-bold">{{ $program->name }}</span>
                            <span class="shrink-0 text-[12px] text-arrow">
                                {{ $program->isCash() ? 'Cash' : 'Goods'.($program->unit ? ' · per '.$program->unit : '') }}{{ $program->one_per_household ? ' · one per household' : '' }}
                            </span>
                        </li>
                    @empty
                        <li class="rounded-[10px] bg-white px-[12px] py-[8px] text-[13px] text-arrow">No program offered yet.</li>
                    @endforelse
                </ul>
            </section>
        @endforeach
    </div>

    {{-- Not in Figma: kept below the cards (spec §2). --}}
    <div class="mt-[8px] flex gap-[14px]">
        @can('cycles.manage')
            <a href="{{ route('cycles.index') }}"
               class="border-gradient pill-button inline-flex h-[39px] w-[262px] items-center justify-center rounded-[50px] text-[18px] font-bold leading-[24px]">Distribution Cycles</a>
        @endcan
        @can('programs.manage')
            <a href="{{ route('programs.index') }}"
               class="border-gradient pill-button inline-flex h-[39px] w-[262px] items-center justify-center rounded-[50px] text-[18px] font-bold leading-[24px]">Manage Programs</a>
        @endcan
    </div>
</x-layouts.app>
