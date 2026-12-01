@php
    // The process as the offices told it (Canva, Dec 4): each step, the office that does it, and the sample account
    // that plays that office in the demo.
    $flows = [
        ['A farmer\'s request: LGU first', 'The farmer only names what they need. The municipality (LGU) is asked first and gives it if it has it.', [
            ['Farmer asks', 'OMAG / Barangay', 'The request is filed at OMAG (walk-in) or by the barangay secretary, with damage photos after a crisis.', 'Encoder_03 / Brgy_Samoki_01'],
            ['OMAG checks', 'OMAG', 'OMAG checks the request and sends it to LGU, or declines it with the reason.', 'Agritech_02'],
            ['LGU confirms', 'LGU', 'LGU says if it has the program: yes approves it; no sends it back to OMAG.', 'LGU_01'],
            ['Approved', 'OMAG', 'The farmer is put on the program in the current claiming cycle and is now on the LGU beneficiary list.', '—'],
            ['Released', 'OMAG / Barangay', 'On the claiming day the farmer receives it and signs the acknowledgment receipt.', 'Agritech_02'],
        ]],
        ['When LGU does not have it', 'OMAG asks DA instead. A program only DA offers goes from OMAG straight to DA.', [
            ['LGU: not available', 'LGU', 'LGU says it has none (e.g. no stock), with the reason.', 'LGU_01'],
            ['OMAG asks DA', 'OMAG', 'OMAG sends the request to DA for the same program.', 'Agritech_02'],
            ['DA decides', 'DA', 'DA approves (the farmer is put on the program) or denies with the reason.', 'DA_01'],
            ['Released', 'OMAG', 'On the claiming day the farmer receives it and signs the acknowledgment receipt.', 'Agritech_02'],
        ]],
        ["DA's masterlist decides",'When DA uploads its validated masterlist, the requests waiting at DA are decided at once.', [
            ['DA uploads', 'DA', 'DA uploads its masterlist (Excel) and sees, before confirming, which waiting requests it approves and which it denies.', 'DA_01'],
            ['On the list: approved', 'DA', 'Matched by RSBSA No., or else by full name and birthdate: the farmer is put on the program in the current cycle.', '—'],
            ['Not on it: denied', 'DA', 'Denied with the reason "Not on DA\'s masterlist"; OMAG and the barangay are told.', '—'],
        ]],
        ['RSBSA number request', 'A farmer without an RSBSA number gets one from DA.', [
            ['OMAG asks', 'OMAG', 'From the farmer\'s profile, OMAG presses Request RSBSA No. (the RSBSA Enrollment Form can be printed from the profile).', 'Encoder_03'],
            ['DA assigns', 'DA', 'DA enters the RSBSA number; it is written on the farmer\'s profile at once.', 'DA_01'],
        ]],
        ['Acknowledgment receipt (AR)','The proof of each release travels back to the office that gave the program.', [
            ['Farmers sign', 'OMAG / Barangay', 'The farmers sign the printed AR on the claiming day; the signed sheet is scanned and uploaded.', 'Agritech_02'],
            ['OMAG signs', 'OMAG', 'OMAG checks the signed sheet and signs the AR in AGAPAY (signature, name and time).', 'Admin_01 / Agritech_02'],
            ['APCO signs', 'APCO', 'For DA programs, APCO signs next. Signing the AR is APCO\'s part in AGAPAY.', 'APCO_01'],
            ['DA or LGU receives', 'DA / LGU', 'The office that gave the program receives the signed AR: its way ends.', 'DA_01 / LGU_01'],
        ]],
    ];
@endphp
<x-layouts.app title="HOW IT WORKS">
    <x-ui.card title="How AGAPAY works">
        <p class="mt-[8px] text-[14px] text-arrow">Each office has its own account. A request or a receipt moves from office to office; each account's
            <b>To do</b> list on Home shows what waits for it, the bell tells it when its turn comes, and each request and receipt shows where it is.</p>
        <p class="mt-[6px] text-[14px] text-arrow">No file goes back and forth between offices: they all work on the same records. DA uploads its
            own masterlist, which decides the requests waiting at DA; only OMAG exports (to print or archive).</p>
        <ol class="mt-[12px] grid grid-cols-6 gap-[10px] text-center text-[12px] font-bold">
            @foreach (['1. Farmers are added (form or DA masterlist)', '2. Farmers are verified (walk-ins approved)', '3. Farmers request help', '4. Offices check and decide', '5. Claiming day: release and AR', '6. Reports'] as $chapter)
                <li class="rounded-[12px] bg-tint px-[8px] py-[10px] text-brand">{{ $chapter }}</li>
            @endforeach
        </ol>
    </x-ui.card>

    @foreach ($flows as [$title, $intro, $steps])
        <x-ui.card :title="$title">
            <p class="mt-[6px] text-[13px] text-arrow">{{ $intro }}</p>
            <ol class="mt-[14px] grid gap-[10px]" style="grid-template-columns: repeat({{ count($steps) }}, minmax(0, 1fr))">
                @foreach ($steps as [$step, $office, $what, $account])
                    <li class="relative rounded-[14px] border-[1.5px] border-brand-soft/50 bg-white px-[12px] py-[10px] text-[13px]">
                        <span class="flex size-[28px] items-center justify-center rounded-full bg-brand text-[13px] font-bold text-white">{{ $loop->iteration }}</span>
                        <p class="mt-[6px] text-[14px] font-bold">{{ $step }}</p>
                        <p class="text-[11px] font-bold tracking-[0.06em] text-brand uppercase">{{ $office }}</p>
                        <p class="mt-[4px] leading-[18px] text-arrow">{{ $what }}</p>
                        <p class="mt-[6px] text-[11px] text-muted">Demo account: <span class="font-mono">{{ $account }}</span></p>
                    </li>
                @endforeach
            </ol>
        </x-ui.card>
    @endforeach
</x-layouts.app>
