@php
    use App\Models\Beneficiary;

    $b = $beneficiary;
    $box = fn (bool $on) => $on ? '☒' : '☐';
    $yesNo = fn (?bool $value) => $box($value === true).' Yes &nbsp; '.$box($value === false).' No';
    $choices = fn (array $options, ?string $chosen) => collect($options)->map(fn ($label, $key) => $box($chosen === (string) $key).' '.e($label))->implode(' &nbsp; ');
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>RSBSA Enrollment Form - {{ $b->fullName() }}</title>
    <style>
        @page { margin: 26px 30px 40px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9px; color: #111; }
        h1 { font-size: 15px; margin: 0; }
        .sub { font-size: 10px; letter-spacing: 0.5px; }
        .part { background: #111; color: #fff; font-weight: bold; font-size: 10px; padding: 3px 6px; margin-top: 8px; }
        table.f { width: 100%; border-collapse: collapse; }
        .f td { border: 0.8px solid #555; padding: 3px 5px; vertical-align: top; }
        .lbl { display: block; font-size: 7px; color: #444; text-transform: uppercase; }
        .val { font-size: 10px; font-weight: bold; }
        .note { font-size: 8px; color: #333; margin-top: 4px; }
        .sig td { border: none; text-align: center; padding-top: 26px; font-size: 8px; }
        .line { border-top: 0.8px solid #000; padding-top: 2px; }
        .footer { position: fixed; bottom: -26px; left: 0; right: 0; font-size: 7.5px; color: #666; }
    </style>
</head>
<body>
    <div class="footer">Filled from AGAPAY (OMAG Bontoc) on {{ now()->format('M j, Y g:i A') }} in the layout of the RSBSA Enrollment Form, revised version 01-2024. For OMAG's records and submission to DA.</div>

    <x-doc.gov-header />
    <div style="text-align: center;">
        <div class="sub">REGISTRY SYSTEM FOR BASIC SECTORS IN AGRICULTURE</div>
        <h1>RSBSA Enrollment Form</h1>
    </div>

    <div class="part">PART 1: PERSONAL INFORMATION</div>
    <table class="f">
        <tr>
            <td style="width: 30%"><span class="lbl">Surname</span><span class="val">{{ $b->last_name }}</span></td>
            <td style="width: 30%"><span class="lbl">First name</span><span class="val">{{ $b->first_name }}</span></td>
            <td><span class="lbl">Middle name</span><span class="val">{{ $b->middle_name ?: '—' }}</span></td>
            <td><span class="lbl">Extension name</span><span class="val">{{ $b->name_extension ?: '—' }}</span></td>
        </tr>
        <tr>
            <td colspan="2"><span class="lbl">Sex</span>{!! $choices(Beneficiary::SEXES, $b->sex) !!}</td>
            <td colspan="2"><span class="lbl">RSBSA number (system-generated), if registered</span><span class="val">{{ $b->rsbsa_number ?: 'N/A' }}</span></td>
        </tr>
        <tr>
            <td colspan="4"><span class="lbl">Permanent address: house/lot/bldg no., street/subdivision, sitio/purok, barangay, city/municipality, province, region</span>
                <span class="val">{{ $b->fullAddress() }}</span></td>
        </tr>
        <tr>
            <td><span class="lbl">Date of birth</span><span class="val">{{ $b->birthdate?->format('M d, Y') }}</span></td>
            <td><span class="lbl">Place of birth</span><span class="val">{{ $b->place_of_birth ?: '—' }}</span></td>
            <td colspan="2"><span class="lbl">Mobile number</span><span class="val">{{ $b->contact_number ?: '—' }}</span></td>
        </tr>
        <tr>
            <td colspan="2"><span class="lbl">Mother's maiden name</span><span class="val">{{ $b->mother_maiden_name ?: '—' }}</span></td>
            <td colspan="2"><span class="lbl">Highest formal education</span><span class="val">{{ Beneficiary::EDUCATIONS[$b->education] ?? '—' }}</span></td>
        </tr>
        <tr>
            <td colspan="2"><span class="lbl">Civil status</span>{!! $choices(Beneficiary::CIVIL_STATUSES, $b->civil_status) !!}</td>
            <td colspan="2"><span class="lbl">Name of spouse, if married</span><span class="val">{{ $b->spouse_name ?: '—' }}</span></td>
        </tr>
        <tr>
            <td colspan="2"><span class="lbl">Religion</span>{!! $choices(Beneficiary::RELIGIONS, $b->religion) !!}</td>
            <td colspan="2"><span class="lbl">Submitted valid proof of identity</span><span class="val">{{ $b->validIdLabel() ?? '—' }}{{ $b->valid_id_number ? ' · No. '.$b->valid_id_number : '' }}</span></td>
        </tr>
        <tr>
            <td colspan="2"><span class="lbl">Part of indigenous cultural community (ICC) / indigenous peoples (IPs)</span>{!! $yesNo($b->is_ip) !!} &nbsp; {{ $b->ip_group }}</td>
            <td><span class="lbl">Person with disability (PWD)</span>{!! $yesNo($b->is_pwd) !!}</td>
            <td><span class="lbl">4Ps beneficiary</span>{!! $yesNo($b->is_4ps) !!}</td>
        </tr>
        <tr>
            <td colspan="4"><span class="lbl">Membership in farmers or irrigators association / cooperative / organization</span><span class="val">{{ $b->organization ?: '—' }}</span></td>
        </tr>
    </table>

    <div class="part">PART 2: LIVELIHOOD PROFILE</div>
    <table class="f"><tr><td>{!! $choices(Beneficiary::LIVELIHOODS, $b->livelihood) !!}</td></tr></table>

    <div class="part">PART 3: FARM PARCEL INFORMATION</div>
    <table class="f">
        <tr>
            <td style="width: 34%"><span class="lbl">Farm location</span><span class="val">{{ $b->barangay?->name }}, {{ Beneficiary::MUNICIPALITY }}, {{ Beneficiary::PROVINCE }}</span>
                @if ($b->farm_latitude)<br><span class="lbl">GPS</span>{{ $b->farm_latitude }}, {{ $b->farm_longitude }}@endif</td>
            <td><span class="lbl">Total parcel area (ha)</span><span class="val">{{ $b->farm_area_ha ?? '—' }}</span></td>
            <td><span class="lbl">Commodity</span><span class="val">{{ $b->crop_type ?: '—' }}</span></td>
            <td><span class="lbl">Farm type</span><span class="val">{{ Beneficiary::FARM_TYPES[$b->farm_type] ?? '—' }}</span></td>
            <td><span class="lbl">Organic agri?</span>{!! $yesNo($b->is_organic) !!}</td>
        </tr>
        <tr>
            <td><span class="lbl">Within ancestral domain (AD)</span>{!! $yesNo($b->within_ancestral_domain) !!}</td>
            <td colspan="2"><span class="lbl">Agrarian reform beneficiary (ARB)</span>{!! $yesNo($b->is_arb) !!}</td>
            <td colspan="2"><span class="lbl">Proof of land ownership / farming agreement</span><span class="val">{{ Beneficiary::OWNERSHIP_DOCUMENTS[$b->ownership_document] ?? '—' }}</span></td>
        </tr>
        <tr>
            <td colspan="5"><span class="lbl">Type of ownership / tenure</span>{!! $choices(Beneficiary::TENURES, $b->tenure) !!}</td>
        </tr>
    </table>

    <div class="part">PART 4: CONSENT DECLARATION AND DATA PRIVACY POLICY</div>
    <p class="note">I hereby declare that all information indicated in this form are true, correct and complete, and that they may be used by the Department of
        Agriculture for the purposes of registration to the RSBSA and other legitimate interests of the Department pursuant to its mandates.
        Consent recorded in AGAPAY: {{ $b->consent_confirmed_at ? $b->consent_confirmed_at->format('M j, Y') : 'not recorded' }}.</p>
    <table class="f sig" style="margin-top: 6px;">
        <tr>
            <td><div class="line">Date</div></td>
            <td><div class="line">Printed name of registrant: {{ $b->fullName() }}</div></td>
            <td><div class="line">Signature / thumbmark</div></td>
        </tr>
        <tr>
            <td><div class="line">Barangay Chairperson</div></td>
            <td><div class="line">City/Municipal Agriculturist (C/MA)</div></td>
            <td><div class="line">Enumerator</div></td>
        </tr>
    </table>
</body>
</html>
