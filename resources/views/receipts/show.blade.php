@php
    use App\Models\AcknowledgmentReceipt;
    use App\Models\Role;

    $stage = $receipt->stage();
    $turn = $receipt->turn();
    $waitingFor = $turn ? Role::OFFICES[$turn[0]] : null;
    $stamp = fn ($user, $at) => $user && $at ? ($user->name ?: $user->username).' · '.$at->format('M j, Y g:i A') : '—';
@endphp
<x-layouts.app title="ACKNOWLEDGMENT RECEIPT">
    @if (session('status'))
        <p class="flash rounded-[10px] border-[1.5px] border-ok bg-white px-[16px] py-[10px] text-[14px] font-bold" role="status" data-autohide>{{ session('status') }}</p>
    @endif
    @if ($errors->getBag('workflow')->any())
        <p class="flash rounded-[10px] border-[1.5px] border-bad bg-white px-[16px] py-[10px] text-[14px] font-bold text-danger" role="alert">{{ $errors->getBag('workflow')->first() }}</p>
    @endif

    <x-ui.card title="AR {{ $receipt->label() }}">
        <x-slot:actions>
            <a href="{{ route('receipts.index') }}" class="text-[13px] font-bold text-brand hover:underline">&lsaquo; All receipts</a>
        </x-slot:actions>
        <div class="mt-[18px]"><x-workflow.stepper :steps="$receipt->stepper()" /></div>
        <p class="mt-[14px] text-center text-[14px] font-bold">
            {{ AcknowledgmentReceipt::STAGES[$stage] }}{{ $waitingFor ? ' — '.$waitingFor : '' }}{{ $myTurn ? ' (your office)' : '' }}.
        </p>
    </x-ui.card>

    <div class="grid grid-cols-[1fr_420px] items-start gap-[14px]">
        <x-ui.card title="Receipt">
            <dl class="mt-[12px] grid grid-cols-[170px_1fr] gap-y-[6px] text-[14px]">
                <dt class="text-muted">Program</dt><dd class="font-bold">{{ $receipt->intervention->sourcedName() }}</dd>
                <dt class="text-muted">Cycle</dt><dd class="font-bold">{{ $receipt->cycle->label }} ({{ $receipt->cycle->code }})</dd>
                <dt class="text-muted">Claiming date</dt><dd class="font-bold">{{ $receipt->cycle->claimingLabel() }}</dd>
                <dt class="text-muted">Farmers' signed sheet</dt>
                <dd class="font-bold">
                    @forelse ($receipt->signedSheets as $sheet)
                        <a href="{{ route('claiming.signed.download', $sheet) }}" class="text-brand hover:underline">{{ $sheet->original_name }}</a>@unless ($loop->last), @endunless
                    @empty
                        Not uploaded yet (Claiming Calendar &rsaquo; {{ $receipt->cycle->code }})
                    @endforelse
                </dd>
                <dt class="text-muted">OMAG signed</dt><dd class="font-bold">{{ $stamp($receipt->omagSigner, $receipt->omag_signed_at) }}@if ($receipt->omag_signature)<img src="{{ route('receipts.signature', [$receipt, 'omag']) }}" alt="OMAG signature" class="mt-[2px] h-[44px] rounded-[6px] border border-black/10 bg-white px-[6px]">@endif</dd>
                @if ($receipt->isDa())
                    <dt class="text-muted">APCO signed</dt><dd class="font-bold">{{ $stamp($receipt->apcoSigner, $receipt->apco_signed_at) }}@if ($receipt->apco_signature)<img src="{{ route('receipts.signature', [$receipt, 'apco']) }}" alt="APCO signature" class="mt-[2px] h-[44px] rounded-[6px] border border-black/10 bg-white px-[6px]">@endif</dd>
                @endif
                <dt class="text-muted">{{ $receipt->isDa() ? 'DA' : 'LGU' }} received</dt><dd class="font-bold">{{ $stamp($receipt->receiver, $receipt->received_at) }}@if ($receipt->receiver_signature)<img src="{{ route('receipts.signature', [$receipt, 'receiver']) }}" alt="{{ $receipt->isDa() ? 'DA' : 'LGU' }} signature" class="mt-[2px] h-[44px] rounded-[6px] border border-black/10 bg-white px-[6px]">@endif</dd>
            </dl>
            <a href="{{ route('receipts.print', $receipt) }}" target="_blank" class="border-gradient pill-button mt-[14px] inline-block rounded-[50px] px-[18px] py-[6px] text-[13px] font-bold">Print AR (with signatures)</a>
        </x-ui.card>

        <x-ui.card title="{{ $myTurn ? 'Your step' : 'Next step' }}">
            <div class="mt-[12px] flex flex-col gap-[10px] text-[13px]">
                @if (! $myTurn)
                    <p class="text-arrow">{{ $waitingFor ? "This receipt is waiting for {$waitingFor}." : 'This receipt was received. Nothing more to do.' }}</p>
                @elseif ($stage === AcknowledgmentReceipt::FARMERS)
                    <p>Upload the farmers' signed sheet on the claiming day's page.</p>
                    @can('claiming.view')<a href="{{ route('claiming.show', $receipt->cycle) }}" class="bg-brand-button gradient-button inline-block rounded-[50px] px-[18px] py-[9px] text-center text-[13px] font-bold text-white">Open the claiming day</a>@endcan
                @elseif (in_array($stage, [AcknowledgmentReceipt::OMAG, AcknowledgmentReceipt::APCO], true))
                    <p>Check the farmers' signed sheet, then sign the AR for your office: the AR opens, you draw or attach your signature, and it is printed on the AR with your name and the time.</p>
                    <button type="button" x-data @click="$dispatch('open-modal', 'sign-ar')" class="bg-brand-button gradient-button h-[38px] w-full rounded-[50px] text-[13px] font-bold text-white">Sign the AR</button>
                    <x-workflow.sign-modal name="sign-ar" :title="'Sign the AR · '.$receipt->label()" :action="route('receipts.sign', $receipt)"
                                           :document="route('receipts.print', $receipt)" button="Sign the AR" :signer="auth()->user()->displayName().' · '.auth()->user()->officeLabel()" />
                @elseif ($stage === AcknowledgmentReceipt::RECEIVE)
                    <p>The AR is signed by the offices before you. Receive it with your signature to close it.</p>
                    <button type="button" x-data @click="$dispatch('open-modal', 'receive-ar')" class="bg-brand-button gradient-button h-[38px] w-full rounded-[50px] text-[13px] font-bold text-white">Receive the AR</button>
                    <x-workflow.sign-modal name="receive-ar" :title="'Receive the AR · '.$receipt->label()" :action="route('receipts.receive', $receipt)"
                                           :document="route('receipts.print', $receipt)" button="Receive the AR" :signer="auth()->user()->displayName().' · '.auth()->user()->officeLabel()" />
                @endif
                @error('signature', 'workflow') <p class="text-[12px] font-bold text-danger">{{ $message }}</p> @enderror
            </div>
        </x-ui.card>
    </div>

    <div class="grid grid-cols-2 items-start gap-[14px]">
        <x-ui.card title="History">
            <div class="mt-[12px]"><x-workflow.timeline :steps="$receipt->steps" /></div>
        </x-ui.card>
        <x-ui.card title="Messages">
            <div class="mt-[12px]"><x-workflow.thread :messages="$receipt->messages" :action="route('receipts.message', $receipt)" /></div>
        </x-ui.card>
    </div>
</x-layouts.app>
