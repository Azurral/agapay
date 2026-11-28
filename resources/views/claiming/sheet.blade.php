@php
    // DA's "Acknowledgment Receipt Form (Individual)" (manuscript Appendix C): one page per barangay, DA's columns.
    $receipt ??= null;
    $isDa = $intervention->source === 'da';
    $byBarangay = $records->groupBy(fn ($r) => $r->beneficiary->barangay?->name ?? 'No barangay');
    if ($byBarangay->isEmpty()) {
        $byBarangay = collect(['—' => collect()]);
    }
    $stamp = fn ($user, $at) => $user && $at ? 'Signed in AGAPAY by '.($user->name ?: $user->username).' on '.$at->format('M j, Y g:i A') : null;
    // The signature each office drew or attached, embedded in the PDF (DomPDF cannot fetch private files by URL).
    $image = function (?string $path) {
        $disk = \Illuminate\Support\Facades\Storage::disk(\App\Models\DamagePhoto::disk());

        return $path && $disk->exists($path) ? 'data:image/'.(str_ends_with(strtolower($path), '.png') ? 'png' : 'jpeg').';base64,'.base64_encode($disk->get($path)) : null;
    };
    $signers = [
        ['Signed by', 'Office of the Municipal Agriculturist (OMAG)', $stamp($receipt?->omagSigner, $receipt?->omag_signed_at), $image($receipt?->omag_signature)],
        ...($isDa ? [['Signed by', 'APCO (Agricultural Program Coordinating Officer)', $stamp($receipt?->apcoSigner, $receipt?->apco_signed_at), $image($receipt?->apco_signature)]] : []),
        ['Received by', $isDa ? 'Department of Agriculture (DA)' : 'Municipal Government of Bontoc (LGU)', $stamp($receipt?->receiver, $receipt?->received_at), $image($receipt?->receiver_signature)],
    ];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Acknowledgment Receipt</title>
    <style>
        @page { margin: 26px 28px 40px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 8.5px; color: #111; }
        h1 { text-align: center; font-size: 12px; margin: 4px 0 2px; }
        .meta { width: 100%; margin-top: 4px; font-size: 9px; }
        .meta td { padding: 1px 0; }
        .note { margin-top: 3px; font-size: 8px; color: #333; }
        table.rows { width: 100%; border-collapse: collapse; margin-top: 6px; }
        .rows th, .rows td { border: 0.8px solid #000; padding: 4px 3px; vertical-align: middle; }
        .rows th { background: #eee; font-size: 7.5px; text-align: center; }
        .rows td.sig { height: 24px; width: 110px; }
        .rows tr { page-break-inside: avoid; }
        .c { text-align: center; }
        .signs { width: 100%; margin-top: 22px; }
        .signs td { padding: 0 10px; vertical-align: bottom; text-align: center; font-size: 8.5px; }
        .line { border-top: 0.8px solid #000; margin-top: 26px; padding-top: 2px; font-weight: bold; }
        .footer { position: fixed; bottom: -26px; left: 0; right: 0; font-size: 7.5px; color: #666; }
        .page { page-break-after: always; }
        .page:last-child { page-break-after: auto; }
    </style>
</head>
<body>
    <div class="footer">Printed from AGAPAY on {{ now()->format('M j, Y g:i A') }} · {{ $cycle->code }} · {{ strtoupper($intervention->source) }} - {{ $intervention->name }} · in the format of DA's Acknowledgment Receipt Form (Individual)</div>

    @foreach ($byBarangay as $barangay => $rows)
        <div class="page">
            <x-doc.gov-header />
            <h1>Acknowledgment Receipt Form (Individual)</h1>
            @if ($isDa)
                <p class="note" style="text-align: center; margin-top: 0;">Department of Agriculture – Regional Field Office, Cordillera Administrative Region program</p>
            @endif

            <table class="meta">
                <tr>
                    <td style="width: 50%"><b>PROVINCE:</b> MOUNTAIN PROVINCE</td>
                    <td><b>Program:</b> {{ $isDa ? 'DA' : 'LGU' }} - {{ $intervention->name }} · {{ $cycle->label }} ({{ $cycle->code }})</td>
                </tr>
                <tr>
                    <td><b>MUNICIPALITY:</b> BONTOC &nbsp; &nbsp; <b>BARANGAY:</b> {{ mb_strtoupper($barangay) }}</td>
                    <td><b>Claiming date:</b> {{ $cycle->claimingLabel() }} &nbsp; <b>Venue:</b> {{ $cycle->venue ?: '____________________' }}</td>
                </tr>
            </table>
            <p class="note">I acknowledge receipt of the item / assistance stated below. Each farmer signs (or affixes a thumbmark) personally upon receiving.</p>

            <table class="rows">
                <thead>
                    <tr>
                        <th rowspan="2" style="width: 20px">NO.</th>
                        <th rowspan="2" style="width: 90px">SYSTEM GENERATED RSBSA NUMBER</th>
                        <th colspan="3">NAME</th>
                        <th rowspan="2" style="width: 58px">Date of Birth (YYYY-MM-DD)</th>
                        <th rowspan="2" style="width: 58px">Farm Location (Barangay)</th>
                        <th rowspan="2" style="width: 34px">Gender (M/F)</th>
                        <th rowspan="2" style="width: 28px">ARB (Y/N)</th>
                        <th rowspan="2" style="width: 78px">Name of Intervention/ Variety</th>
                        <th rowspan="2" style="width: 34px">Lot No. if applicable</th>
                        <th rowspan="2" style="width: 46px">No. of Kgs/ bags/ heads</th>
                        <th rowspan="2" style="width: 50px">Date Received</th>
                        <th rowspan="2">SIGNATURE</th>
                    </tr>
                    <tr>
                        <th style="width: 74px">Last Name + Suffix</th>
                        <th style="width: 66px">First Name</th>
                        <th style="width: 60px">Middle Name</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $record)
                        @php($farmer = $record->beneficiary)
                        <tr>
                            <td class="c">{{ $loop->iteration }}</td>
                            <td>{{ $farmer->rsbsaDisplay() }}</td>
                            <td>{{ trim($farmer->last_name.' '.$farmer->name_extension) }}</td>
                            <td>{{ $farmer->first_name }}</td>
                            <td>{{ $farmer->middle_name }}</td>
                            <td class="c">{{ $farmer->birthdate?->format('Y-m-d') }}</td>
                            <td>{{ $farmer->barangay?->name }}</td>
                            <td class="c">{{ $farmer->sex }}</td>
                            <td class="c">{{ $farmer->is_arb === null ? '' : ($farmer->is_arb ? 'Y' : 'N') }}</td>
                            <td>{{ $intervention->name }}</td>
                            <td></td>
                            <td class="c">{{ $record->quantityDisplay() }}</td>
                            <td class="c">{{ $record->isClaimed() ? $record->date_distributed?->format('Y-m-d') : '' }}</td>
                            <td class="sig"></td>
                        </tr>
                    @empty
                        <tr><td colspan="14">No farmer is listed for this program in this cycle.</td></tr>
                    @endforelse
                </tbody>
            </table>

            @if ($loop->last)
                {{-- Each office's signature: signed in AGAPAY by the account, name and time (panel, Dec 4), or a line still to sign. --}}
                <table class="signs">
                    <tr>
                        @foreach ($signers as [$role, $office, $signed, $signature])
                            <td>
                                @if ($signature)
                                    <img src="{{ $signature }}" alt="" style="height: 38px; max-width: 170px;">
                                @endif
                                @if ($signed)
                                    <div style="font-size: 8px; color: #11692e; font-weight: bold;">{{ $signed }}</div>
                                @endif
                                <div class="line">{{ $role }}</div>{{ $office }}
                            </td>
                        @endforeach
                    </tr>
                </table>
            @endif
        </div>
    @endforeach
</body>
</html>
