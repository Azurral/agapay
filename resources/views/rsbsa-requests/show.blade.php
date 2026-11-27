@php
    use App\Models\Role;
    use App\Models\RsbsaRequest;

    $waitingFor = Role::OFFICES[$item->currentOffice()] ?? null;
    $input = 'h-[38px] min-w-0 flex-1 rounded-[50px] border-[1.5px] border-black/15 px-[14px] text-[13px] outline-none focus:border-brand-soft';
    $primary = 'bg-brand-button gradient-button h-[38px] rounded-[50px] px-[18px] text-[13px] font-bold text-white';
    $secondary = 'h-[38px] rounded-[50px] border-[1.5px] border-bad bg-white px-[16px] text-[13px] font-bold';
@endphp
<x-layouts.app title="RSBSA NO. REQUEST">
    @if (session('status'))
        <p class="flash rounded-[10px] border-[1.5px] border-ok bg-white px-[16px] py-[10px] text-[14px] font-bold" role="status" data-autohide>{{ session('status') }}</p>
    @endif
    @if ($errors->getBag('workflow')->any())
        <p class="flash rounded-[10px] border-[1.5px] border-bad bg-white px-[16px] py-[10px] text-[14px] font-bold text-danger" role="alert">{{ $errors->getBag('workflow')->first() }}</p>
    @endif

    <x-ui.card title="{{ $item->label() }}">
        <x-slot:actions>
            <a href="{{ route('rsbsa-requests.index') }}" class="text-[13px] font-bold text-brand hover:underline">&lsaquo; All RSBSA No. requests</a>
        </x-slot:actions>
        <div class="mt-[18px]"><x-workflow.stepper :steps="$item->stepper()" /></div>
        <p class="mt-[14px] text-center text-[14px] font-bold">
            {{ $waitingFor ? "Waiting for {$waitingFor}".($myTurn ? ' — your office' : '').'.' : $item->statusLabel().($item->assigned_number ? ': '.$item->assigned_number : '').'.' }}
        </p>
    </x-ui.card>

    <div class="grid grid-cols-[1fr_420px] items-start gap-[14px]">
        <x-ui.card title="Farmer">
            <dl class="mt-[12px] grid grid-cols-[160px_1fr] gap-y-[6px] text-[14px]">
                <dt class="text-muted">Name</dt><dd class="font-bold"><a href="{{ route('beneficiaries.show', $item->beneficiary) }}" class="hover:text-brand hover:underline">{{ $item->beneficiary->fullName() }}</a></dd>
                <dt class="text-muted">Birthdate</dt><dd class="font-bold">{{ $item->beneficiary->birthdate?->format('M j, Y') }}</dd>
                <dt class="text-muted">Address</dt><dd class="font-bold">{{ $item->beneficiary->fullAddress() }}</dd>
                <dt class="text-muted">Farm</dt><dd class="font-bold">{{ $item->beneficiary->farmAreaDisplay() ?? '—' }} · {{ $item->beneficiary->crop_type ?? '—' }}</dd>
                <dt class="text-muted">Asked by</dt><dd class="font-bold">{{ $item->creator?->username }} · {{ $item->created_at->format('M j, Y g:i A') }}</dd>
            </dl>
            <a href="{{ route('beneficiaries.rsbsa-form', $item->beneficiary) }}" target="_blank" class="border-gradient pill-button mt-[14px] inline-block rounded-[50px] px-[18px] py-[6px] text-[13px] font-bold">Print RSBSA Enrollment Form</a>
        </x-ui.card>

        <x-ui.card title="{{ $myTurn ? 'Your step' : 'Next step' }}">
            <div class="mt-[12px] flex flex-col gap-[10px] text-[13px]">
                @if (! $myTurn)
                    <p class="text-arrow">{{ $waitingFor ? "This request is waiting for {$waitingFor}." : 'Nothing more to do on this request.' }}</p>
                @elseif ($item->status === RsbsaRequest::RETURNED)
                    <p>APCO returned the request: see the history and messages, fix the profile, then send it again.</p>
                    <form method="POST" action="{{ route('rsbsa-requests.resend', $item) }}" class="flex gap-[8px]">
                        @csrf
                        <input name="note" maxlength="500" placeholder="What was fixed (optional)" class="{{ $input }}">
                        <button type="submit" class="{{ $primary }}">Send again</button>
                    </form>
                @elseif ($item->status === RsbsaRequest::WITH_APCO)
                    <p>Check the farmer's details (print the enrollment form), then send the request to DA or return it to OMAG.</p>
                    <form method="POST" action="{{ route('rsbsa-requests.screen', $item) }}" class="flex gap-[8px]">
                        @csrf
                        <input type="hidden" name="pass" value="1">
                        <input name="note" maxlength="500" placeholder="Note (optional)" class="{{ $input }}">
                        <button type="submit" class="{{ $primary }}">Send to DA</button>
                    </form>
                    <form method="POST" action="{{ route('rsbsa-requests.screen', $item) }}" class="flex gap-[8px]">
                        @csrf
                        <input type="hidden" name="pass" value="0">
                        <input name="note" maxlength="500" required placeholder="What OMAG must fix" class="{{ $input }}">
                        <button type="submit" class="{{ $secondary }}">Return to OMAG</button>
                    </form>
                @elseif ($item->status === RsbsaRequest::WITH_DA)
                    <p>Assign the farmer's RSBSA number (it is written on the profile), or deny the request.</p>
                    <form method="POST" action="{{ route('rsbsa-requests.decide', $item) }}" class="flex gap-[8px]">
                        @csrf
                        <input type="hidden" name="assign" value="1">
                        <input name="number" maxlength="50" required placeholder="RSBSA No., e.g. 14-44-04-001-000181" class="{{ $input }}">
                        <button type="submit" class="{{ $primary }}">Assign</button>
                    </form>
                    <form method="POST" action="{{ route('rsbsa-requests.decide', $item) }}" class="flex gap-[8px]">
                        @csrf
                        <input type="hidden" name="assign" value="0">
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
            <div class="mt-[12px]"><x-workflow.thread :messages="$item->messages" :action="route('rsbsa-requests.message', $item)" /></div>
        </x-ui.card>
    </div>
</x-layouts.app>
