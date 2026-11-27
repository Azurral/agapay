@props(['steps'])
{{-- Where it is between offices (panel, Dec 4: "show how it flows"): done steps green, the current one highlighted
     with its office, a denial red, steps still to come grey. --}}
@php($offices = ['omag' => 'OMAG', 'lgu' => 'LGU', 'apco' => 'APCO', 'da' => 'DA', 'barangay' => 'Barangay'])
<ol class="flex items-start" aria-label="Steps">
    @foreach ($steps as $step)
        <li class="relative flex flex-1 flex-col items-center text-center" @if ($step['state'] === 'current') aria-current="step" @endif>
            @unless ($loop->first)
                <span @class(['absolute top-[17px] right-1/2 h-[3px] w-full -translate-x-[0px]',
                    'bg-ok' => in_array($step['state'], ['done', 'current', 'stopped'], true),
                    'bg-black/10' => $step['state'] === 'todo'])></span>
            @endunless
            <span @class([
                'relative z-10 flex size-[36px] items-center justify-center rounded-full border-[3px] text-[14px] font-bold',
                'border-ok bg-ok text-white' => $step['state'] === 'done',
                'border-brand bg-white text-brand ring-4 ring-brand-soft/30' => $step['state'] === 'current',
                'border-bad bg-bad text-white' => $step['state'] === 'stopped',
                'border-black/15 bg-white text-muted' => $step['state'] === 'todo',
            ])>{{ $step['state'] === 'done' ? '✓' : ($step['state'] === 'stopped' ? '✕' : $loop->iteration) }}</span>
            <span @class(['mt-[6px] text-[13px] font-bold leading-[17px]', 'text-brand' => $step['state'] === 'current', 'text-muted' => $step['state'] === 'todo'])>{{ $step['label'] }}</span>
            @if ($step['office'] !== '' && isset($offices[$step['office']]))
                <span class="text-[11px] font-semibold text-muted">{{ $offices[$step['office']] }}</span>
            @endif
            @if ($step['state'] === 'current')
                <span class="mt-[2px] rounded-full bg-brand px-[8px] text-[10px] font-bold text-white">NOW</span>
            @endif
        </li>
    @endforeach
</ol>
