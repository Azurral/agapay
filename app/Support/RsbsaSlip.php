<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\Barangay;
use App\Models\Beneficiary;
use Illuminate\Support\Carbon;

/**
 * The RSBSA Updating Slips (manuscript Appendix B) filled from a profile's last change in the audit trail:
 *   Slip A, change of personal information: FROM / TO / REMARKS for the full name, birth date, address, and the
 *           other details by DA's info codes (1 civil status, 2 sex, 3 birthplace, 4 mother's maiden name,
 *           5 contact number, 7 FCA membership, 8 religion or IP/ICC, 9 PWD / 4Ps).
 *   Slip B, change of farm parcel information: the livelihood and the farm parcel as recorded now.
 * Remarks follow the slip's legend: A for a correction, C for additional or new information.
 */
final class RsbsaSlip
{
    public const A_FIELDS = ['first_name', 'middle_name', 'last_name', 'name_extension', 'birthdate', 'house_no', 'street', 'sitio', 'barangay_id',
        'civil_status', 'spouse_name', 'sex', 'place_of_birth', 'mother_maiden_name', 'contact_number', 'organization', 'religion', 'is_ip',
        'ip_group', 'is_pwd', 'is_4ps'];

    public const B_FIELDS = ['livelihood', 'barangay_id', 'farm_area_ha', 'crop_type', 'farm_type', 'is_organic', 'is_arb', 'within_ancestral_domain',
        'tenure', 'ownership_document', 'farm_latitude', 'farm_longitude'];

    /** @return array{change: ?AuditLog, from: Beneficiary, to: Beneficiary, rows: list<array{code: string, label: string, from: string, to: string, remark: string}>} */
    public static function build(Beneficiary $beneficiary, string $slip): array
    {
        $fields = $slip === 'a' ? self::A_FIELDS : self::B_FIELDS;
        $change = AuditLog::where(['auditable_type' => $beneficiary->getMorphClass(), 'auditable_id' => $beneficiary->id])
            ->where('action', 'Updated Beneficiary Profile')->latest('id')->get()
            ->first(fn (AuditLog $log) => array_intersect(array_keys((array) $log->new_values), $fields) !== []);

        $to = $beneficiary;
        $from = (clone $beneficiary)->setRawAttributes($beneficiary->getAttributes());
        foreach ((array) ($change?->old_values ?? []) as $key => $value) {
            if (in_array($key, $fields, true) && $key !== 'contact_number') {
                $from->setAttribute($key, $value);
            }
        }
        $contactChanged = array_key_exists('contact_number', (array) ($change?->new_values ?? []));

        $rows = $slip === 'a' ? [
            ['', 'Full name (first, middle, surname, ext.)', fn (Beneficiary $b) => $b->fullName()],
            ['', 'Birth date', fn (Beneficiary $b) => $b->birthdate ? Carbon::parse($b->birthdate)->format('F d, Y') : ''],
            ['', 'Complete address', fn (Beneficiary $b) => self::address($b)],
            ['1', 'Civil status', fn (Beneficiary $b) => (Beneficiary::CIVIL_STATUSES[$b->civil_status] ?? '').($b->spouse_name ? " (spouse: {$b->spouse_name})" : '')],
            ['2', 'Sex', fn (Beneficiary $b) => Beneficiary::SEXES[$b->sex] ?? ''],
            ['3', 'Birthplace', fn (Beneficiary $b) => (string) $b->place_of_birth],
            ['4', "Mother's maiden name", fn (Beneficiary $b) => (string) $b->mother_maiden_name],
            ['5', 'Contact number', fn (Beneficiary $b) => $b === $from && $contactChanged ? '(earlier number)' : (string) $to->contact_number],
            ['7', 'FCA membership', fn (Beneficiary $b) => (string) $b->organization],
            ['8', 'Religion / IP or ICC affiliation', fn (Beneficiary $b) => trim((Beneficiary::RELIGIONS[$b->religion] ?? '').($b->is_ip ? ' · IP: '.($b->ip_group ?: 'Yes') : ''), ' ·')],
            ['9', 'Vulnerability (PWD, 4Ps)', fn (Beneficiary $b) => implode(', ', array_filter([$b->is_pwd ? 'PWD' : null, $b->is_4ps ? '4Ps' : null]))],
        ] : [
            ['', 'Livelihood', fn (Beneficiary $b) => Beneficiary::LIVELIHOODS[$b->livelihood] ?? ''],
            ['', 'Farm location', fn (Beneficiary $b) => trim((Barangay::options()[$b->barangay_id] ?? '').', '.Beneficiary::MUNICIPALITY.', '.Beneficiary::PROVINCE, ', ')],
            ['', 'Total area (ha)', fn (Beneficiary $b) => $b->farm_area_ha === null ? '' : number_format((float) $b->farm_area_ha, 2)],
            ['', 'Commodity', fn (Beneficiary $b) => (string) $b->crop_type],
            ['', 'Farm type', fn (Beneficiary $b) => Beneficiary::FARM_TYPES[$b->farm_type] ?? ''],
            ['', 'Organic agri? (Y/N)', fn (Beneficiary $b) => self::yesNo($b->is_organic)],
            ['', 'Agrarian reform beneficiary?', fn (Beneficiary $b) => self::yesNo($b->is_arb)],
            ['', 'Within ancestral domain?', fn (Beneficiary $b) => self::yesNo($b->within_ancestral_domain)],
            ['', 'Ownership type', fn (Beneficiary $b) => Beneficiary::TENURES[$b->tenure] ?? ''],
            ['', 'Ownership document', fn (Beneficiary $b) => Beneficiary::OWNERSHIP_DOCUMENTS[$b->ownership_document] ?? ''],
            ['', 'GPS (georeference)', fn (Beneficiary $b) => $b->farm_latitude ? "{$b->farm_latitude}, {$b->farm_longitude}" : ''],
        ];

        return [
            'change' => $change,
            'from' => $from,
            'to' => $to,
            'rows' => array_map(function (array $row) use ($from, $to) {
                [$code, $label, $value] = $row;
                $old = $value($from);
                $new = $value($to);

                return ['code' => $code, 'label' => $label, 'from' => $old, 'to' => $old === $new ? '' : $new,
                    'remark' => $old === $new ? '' : ($old === '' ? 'C' : 'A')];
            }, $rows),
        ];
    }

    private static function address(Beneficiary $b): string
    {
        return implode(', ', array_filter([$b->house_no, $b->street, $b->sitio, 'Barangay '.(Barangay::options()[$b->barangay_id] ?? ''),
            Beneficiary::MUNICIPALITY, Beneficiary::PROVINCE]));
    }

    private static function yesNo(?bool $value): string
    {
        return $value === null ? '' : ($value ? 'Y' : 'N');
    }
}
