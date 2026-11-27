@php
    $b = $slip['to'];
    $title = $kind === 'a' ? 'UPDATING SLIP A: CHANGE OF PERSONAL INFORMATION' : 'UPDATING SLIP B: CHANGE OF FARM PARCEL INFORMATION';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>RSBSA {{ $title }} - {{ $b->fullName() }}</title>
    <style>
        @page { margin: 26px 30px 40px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9px; color: #111; }
        h1 { font-size: 13px; margin: 2px 0 0; }
        .sub { font-size: 10px; letter-spacing: 0.4px; }
        table.f { width: 100%; border-collapse: collapse; margin-top: 6px; }
        .f th, .f td { border: 0.8px solid #555; padding: 4px 5px; vertical-align: top; }
        .f th { background: #e5e5e5; font-size: 8.5px; }
        .meta td { border: none; padding: 2px 0; font-size: 10px; }
        .note { font-size: 8px; color: #333; margin-top: 4px; }
        .legend { font-size: 7.5px; color: #333; }
        .sig td { border: none; text-align: center; padding-top: 28px; font-size: 8px; }
        .line { border-top: 0.8px solid #000; padding-top: 2px; }
        .footer { position: fixed; bottom: -26px; left: 0; right: 0; font-size: 7.5px; color: #666; }
    </style>
</head>
<body>
    <div class="footer">Filled from AGAPAY (OMAG Bontoc) on {{ now()->format('M j, Y g:i A') }} in the layout of the RSBSA Updating Slip {{ strtoupper($kind) }}{{ $slip['change'] ? ', from the change saved by '.($slip['change']->user?->username ?? 'unknown').' on '.$slip['change']->created_at->format('M j, Y g:i A') : '' }}.</div>

    <x-doc.gov-header />
    <div style="text-align: center;">
        <div class="sub">REGISTRY SYSTEM FOR BASIC SECTORS IN AGRICULTURE (RSBSA)</div>
        <h1>{{ $title }}</h1>
    </div>

    <table class="f meta">
        <tr><td><b>RSBSA No. (system-generated):</b> {{ $b->rsbsa_number ?: 'N/A' }}</td></tr>
        <tr><td><b>Full Name:</b> {{ $b->first_name }} &nbsp; {{ $b->middle_name }} &nbsp; {{ $b->last_name }} &nbsp; {{ $b->name_extension }}
            <span class="legend">(first name, middle name, surname, ext. name)</span></td></tr>
    </table>

    @if (! $slip['change'])
        <p class="note"><b>No change saved in AGAPAY yet:</b> the FROM column shows the record as it is now; write the changes by hand under TO.</p>
    @endif

    <table class="f">
        <thead>
            <tr>
                @if ($kind === 'a')<th style="width: 44px">INFO CODE</th>@endif
                <th style="width: 150px">{{ $kind === 'a' ? 'DETAIL' : 'FARM PARCEL 1 (RSBSA-recorded farm parcel)' }}</th>
                <th>FROM</th>
                <th>TO</th>
                <th style="width: 58px">REMARKS</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($slip['rows'] as $row)
                <tr>
                    @if ($kind === 'a')<td style="text-align: center">{{ $row['code'] }}</td>@endif
                    <td><b>{{ $row['label'] }}</b></td>
                    <td>{{ $row['from'] }}</td>
                    <td>{{ $row['to'] }}</td>
                    <td style="text-align: center">{{ $row['remark'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <p class="legend">
        @if ($kind === 'a')
            INFO CODE: 1 Civil status · 2 Sex · 3 Birthplace · 4 Mother's maiden name · 5 Contact number · 6 Record status · 7 FCA membership ·
            8 Religion or IP/ICC affiliation · 9 Vulnerability classification (PWD, 4Ps).
        @else
            FARM TYPE: Irrigated, Rainfed Upland, Rainfed Lowland (not applicable to livestock and fisheries).
        @endif
        REMARKS: A for correction · B for removal · C for additional/new information.
    </p>

    <p class="note">I hereby declare that all information indicated in this slip are true and correct, and that they may be used by the Local Government Unit
        and the Department of Agriculture for the purposes of updating my information in the RSBSA and other legitimate interests of the Department
        pursuant to its mandates.</p>
    <table class="f sig">
        <tr>
            <td><div class="line">Date</div></td>
            <td><div class="line">Printed name of registrant: {{ $b->fullName() }}</div></td>
            <td><div class="line">Signature of registrant / thumbmark</div></td>
        </tr>
        <tr>
            <td colspan="2"><div class="line">Name and signature · City/Municipal Agriculturist (or authorized C/MAO official)</div></td>
            <td><div class="line">Name and signature · Encoder (from C/MAO or DA-RFO)</div></td>
        </tr>
    </table>
    <p class="note"><b>Data Privacy Policy Notice.</b> The collection of personal information is for documentation, planning, reporting and policy-making in
        availing of agri-fishery related interventions, in compliance with the Data Privacy Act of 2012.</p>
</body>
</html>
