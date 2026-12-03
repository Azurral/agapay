@php
    use App\Models\AssistanceRequest;
    use App\Models\Role;

    $status = $item->status;
    $waitingFor = Role::OFFICES[$item->currentOffice()] ?? null;
    $input = 'h-[38px] min-w-0 flex-1 rounded-[50px] border-[1.5px] border-black/15 px-[14px] text-[13px] outline-none focus:border-brand-soft';
    $primary = 'bg-brand-button gradient-button h-[38px] rounded-[50px] px-[18px] text-[13px] font-bold text-white';
    $secondary = 'h-[38px] rounded-[50px] border-[1.5px] border-bad bg-white px-[16px] text-[13px] font-bold';
@endphp
<x-layouts.app title="REQUEST">
    @if (session('status'))
        <p class="flash rounded-[10px] border-[1.5px] border-ok bg-white px-[16px] py-[10px] text-[14px] font-bold" role="status" data-autohide>{{ session('status') }}</p>
    @endif
    @if ($errors->getBag('workflow')->any())
        <p class="flash rounded-[10px] border-[1.5px] border-bad bg-white px-[16px] py-[10px] text-[14px] font-bold text-danger" role="alert">{{ $errors->getBag('workflow')->first() }}</p>
    @endif

    {{-- Where the request is between offices (panel, Dec 4). --}}
    <x-ui.card title="{{ $item->beneficiary->fullName() }} · {{ $item->itemName() }}">
        <x-slot:actions>
            <a href="{{ route('assistance-requests.index') }}" class="text-[13px] font-bold text-brand hover:underline">&lsaquo; All requests</a>
        </x-slot:actions>
        <div class="mt-[18px]"><x-workflow.stepper :steps="$item->stepper()" /></div>
        <p class="mt-[14px] text-center text-[14px] font-bold">
            @if ($waitingFor)
                Waiting for {{ $waitingFor }}{{ $myTurn ? ' — your office' : '' }}.
            @else
                {{ $item->statusLabel() }}{{ $item->decision_note ? ': '.$item->decision_note : '' }}
            @endif
        </p>
    </x-ui.card>

    <div class="grid grid-cols-[1fr_420px] items-start gap-[14px]">
        <x-ui.card title="Request">
            <dl class="mt-[12px] grid grid-cols-[160px_1fr] gap-y-[6px] text-[14px]">
                <dt class="text-muted">Farmer</dt><dd class="font-bold"><a href="{{ route('beneficiaries.show', $item->beneficiary) }}" class="hover:text-brand hover:underline">{{ $item->beneficiary->fullName() }}</a> &middot; {{ $item->beneficiary->rsbsaDisplay() }}</dd>
                <dt class="text-muted">Barangay</dt><dd class="font-bold">{{ $item->beneficiary->barangay?->name }}</dd>
                <dt class="text-muted">Asked for</dt><dd class="font-bold">{{ $item->requested_item ?? $item->itemName() }}</dd>
                <dt class="text-muted">Program</dt><dd class="font-bold">{{ $item->intervention?->sourcedName() ?? 'Named by OMAG when it sends the request on' }}</dd>
                @if ($item->organization)
                    <dt class="text-muted">Organization</dt><dd class="font-bold">{{ $item->organization }}</dd>
                @endif
                <dt class="text-muted">Quantity</dt><dd class="font-bold">{{ $item->quantity === null ? '—' : rtrim(rtrim((string) $item->quantity, '0'), '.') }}</dd>
                @if ($item->disaster)
                    {{-- Requests filed before Dec 3 named a crisis. --}}
                    <dt class="text-muted">Crisis</dt><dd class="font-bold">{{ $item->disaster->auditRecordLabel() }}</dd>
                @endif
                <dt class="text-muted">Reason</dt><dd class="font-bold">{{ $item->reason ?? '—' }}</dd>
                <dt class="text-muted">Filed</dt><dd class="font-bold">{{ $item->created_at->format('M j, Y g:i A') }}</dd>
                @if ($item->record)
                    <dt class="text-muted">Program record</dt><dd class="font-bold">{{ $item->record->auditRecordLabel() }} &middot; {{ $item->record->claimLabel() }}</dd>
                @endif
            </dl>
            @if ($item->photos->isNotEmpty())
                <p class="mt-[14px] text-[13px] font-bold">Proof photos</p>
                <div class="mt-[6px] flex flex-wrap gap-[8px]">
                    @foreach ($item->photos as $photo)
                        <a href="{{ route('assistance-requests.photo', [$item, $photo]) }}" target="_blank" rel="noopener" class="text-[12px]">
                            <img src="{{ route('assistance-requests.photo', [$item, $photo]) }}" alt="Proof photo {{ $loop->iteration }}" class="h-[90px] w-[130px] rounded-[10px] border border-black/10 object-cover">
                            <span class="block text-muted">{{ $photo->taken_at?->format('M j, Y g:i A') ?? 'no date' }}{{ $photo->distance_m !== null ? ' · '.$photo->distance_m.' m from farm' : '' }}</span>
                        </a>
                    @endforeach
                </div>
            @endif
        </x-ui.card>

        {{-- The step of the office whose turn it is; everyone else sees who it is waiting for. --}}
        <x-ui.card title="{{ $myTurn ? 'Your step' : 'Next step' }}">
            <div class="mt-[12px] flex flex-col gap-[10px] text-[13px]">
                @if (! $myTurn)
                    <p class="text-arrow">{{ $waitingFor ? "This request is waiting for {$waitingFor}." : 'Nothing more to do on this request.' }}</p>
                @elseif ($status === AssistanceRequest::PENDING)
                    {{-- Group, Dec 3: the farmers typed what they need; OMAG names the program, which says whether LGU or DA gives it. --}}
                    @php($sources = $programs->pluck('source', 'id'))
                    <p>Check the request and choose the program for "{{ $item->requested_item ?? $item->itemName() }}". An LGU program goes to LGU (if it does not have it, the request comes back to you to ask DA); a DA program goes to DA.</p>
                    <form method="POST" action="{{ route('assistance-requests.forward', $item) }}" class="flex flex-col gap-[8px]"
                          x-data="{ program: @js((string) old('intervention_id', $item->intervention_id ?? '')), sources: @js($sources) }">
                        @csrf
                        <select name="intervention_id" x-model="program" required class="{{ $input }} cursor-pointer" aria-label="Program to ask for">
                            <option value="">Choose the program</option>
                            @foreach ($programs->groupBy('source') as $source => $group)
                                <optgroup label="{{ $source === 'lgu' ? 'LGU programs' : 'DA programs' }}">
                                    @foreach ($group as $program)
                                        <option value="{{ $program->id }}">{{ $program->name }}</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                        <div class="flex gap-[8px]">
                            <input name="note" maxlength="500" placeholder="Note (optional)" class="{{ $input }}">
                            <button type="submit" class="{{ $primary }}" :disabled="program === ''" x-text="sources[program] === 'da' ? 'Send to DA' : (sources[program] === 'lgu' ? 'Send to LGU' : 'Send to LGU or DA')">Send to {{ $item->intervention?->source === 'da' ? 'DA' : 'LGU' }}</button>
                        </div>
                    </form>
                    <form method="POST" action="{{ route('assistance-requests.decline', $item) }}" class="flex gap-[8px]">
                        @csrf
                        <input name="note" maxlength="500" required placeholder="Reason to decline" class="{{ $input }}">
                        <button type="submit" class="{{ $secondary }}">Decline</button>
                    </form>
                @elseif ($status === AssistanceRequest::NOT_AVAILABLE)
                    @php($sameAtDa = $daPrograms->first(fn ($p) => mb_strtolower($p->name) === mb_strtolower($item->itemName())))
                    <p>LGU does not have it. Ask DA for it; DA approves or denies.</p>
                    <form method="POST" action="{{ route('assistance-requests.forward', $item) }}" class="flex flex-col gap-[8px]">
                        @csrf
                        <select name="intervention_id" required class="{{ $input }} cursor-pointer" aria-label="DA program to ask for">
                            <option value="" @selected(! $sameAtDa)>DA program to ask for</option>
                            @foreach ($daPrograms as $program)
                                <option value="{{ $program->id }}" @selected($sameAtDa?->id === $program->id)>{{ $program->name }}</option>
                            @endforeach
                        </select>
                        <div class="flex gap-[8px]">
                            <input name="note" maxlength="500" placeholder="Note (optional)" class="{{ $input }}">
                            <button type="submit" class="{{ $primary }}">Send to DA</button>
                        </div>
                    </form>
                    <form method="POST" action="{{ route('assistance-requests.decline', $item) }}" class="flex gap-[8px]">
                        @csrf
                        <input name="note" maxlength="500" required placeholder="Reason to decline" class="{{ $input }}">
                        <button type="submit" class="{{ $secondary }}">Decline</button>
                    </form>
                @elseif ($status === AssistanceRequest::WITH_LGU)
                    <p>Does LGU have this program for the farmer?</p>
                    <form method="POST" action="{{ route('assistance-requests.lgu', $item) }}" class="flex gap-[8px]">
                        @csrf
                        <input type="hidden" name="available" value="1">
                        <input name="note" maxlength="500" placeholder="Note (optional)" class="{{ $input }}">
                        <button type="submit" class="{{ $primary }}">Available: approve</button>
                    </form>
                    <form method="POST" action="{{ route('assistance-requests.lgu', $item) }}" class="flex gap-[8px]">
                        @csrf
                        <input type="hidden" name="available" value="0">
                        <input name="note" maxlength="500" required placeholder="Why not (e.g. no stock)" class="{{ $input }}">
                        <button type="submit" class="{{ $secondary }}">Not available</button>
                    </form>
                @elseif ($status === AssistanceRequest::WITH_DA)
                    <p>Decide the request. Approving puts the farmer on the program in the current cycle.</p>
                    <form method="POST" action="{{ route('assistance-requests.decide', $item) }}" class="flex gap-[8px]">
                        @csrf
                        <input type="hidden" name="approve" value="1">
                        <input name="note" maxlength="500" placeholder="Note (optional)" class="{{ $input }}">
                        <button type="submit" class="{{ $primary }}">Approve</button>
                    </form>
                    <form method="POST" action="{{ route('assistance-requests.decide', $item) }}" class="flex gap-[8px]">
                        @csrf
                        <input type="hidden" name="approve" value="0">
                        <input name="note" maxlength="500" required placeholder="Reason to deny" class="{{ $input }}">
                        <button type="submit" class="{{ $secondary }}">Deny</button>
                    </form>
                @endif
            </div>
        </x-ui.card>
    </div>

    <div class="grid grid-cols-2 items-start gap-[14px]">
        <x-ui.card title="History">
            <div class="mt-[12px]"><x-workflow.timeline :steps="$item->steps" /></div>
        </x-ui.card>
        <x-ui.card title="Messages">
            <div class="mt-[12px]"><x-workflow.thread :messages="$item->messages" :action="route('assistance-requests.message', $item)" /></div>
        </x-ui.card>
    </div>
</x-layouts.app>
