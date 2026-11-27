<?php

namespace App\Http\Requests;

use App\Models\Beneficiary;
use Illuminate\Validation\Rule;

/** Field rules shared by Add Beneficiary and the encoder's profile edit. */
trait BeneficiaryRules
{
    /** @return array<string, array<int, mixed>> */
    protected function beneficiaryRules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'birthdate' => ['required', 'date', 'before_or_equal:'.now()->subYears(18)->toDateString()],
            'house_no' => ['nullable', 'string', 'max:100'],
            'street' => ['nullable', 'string', 'max:100'],
            'sitio' => ['required', 'string', 'max:255'],
            'barangay_id' => ['required', 'integer', Rule::exists('barangays', 'id')],
            'contact_number' => ['nullable', 'regex:/^09\d{2}-?\d{3}-?\d{4}$/'],
            'farm_area_ha' => ['nullable', 'numeric', 'min:0', 'max:9999.99'],
            'farm_latitude' => ['nullable', 'required_with:farm_longitude', 'numeric', 'between:-90,90'],
            'farm_longitude' => ['nullable', 'required_with:farm_latitude', 'numeric', 'between:-180,180'],
            'crop_type' => ['nullable', 'string', 'max:255'],
            // The rest of the RSBSA Enrollment Form (revised 01-2024): all optional.
            'name_extension' => ['nullable', 'string', 'max:10'],
            'sex' => ['nullable', Rule::in(array_keys(Beneficiary::SEXES))],
            'place_of_birth' => ['nullable', 'string', 'max:255'],
            'mother_maiden_name' => ['nullable', 'string', 'max:255'],
            'civil_status' => ['nullable', Rule::in(array_keys(Beneficiary::CIVIL_STATUSES))],
            'spouse_name' => ['nullable', 'string', 'max:255'],
            'religion' => ['nullable', Rule::in(array_keys(Beneficiary::RELIGIONS))],
            'education' => ['nullable', Rule::in(array_keys(Beneficiary::EDUCATIONS))],
            'is_pwd' => ['nullable', 'boolean'],
            'is_4ps' => ['nullable', 'boolean'],
            'is_ip' => ['nullable', 'boolean'],
            'ip_group' => ['nullable', 'string', 'max:255'],
            'organization' => ['nullable', 'string', 'max:255'],
            'livelihood' => ['nullable', Rule::in(array_keys(Beneficiary::LIVELIHOODS))],
            'farm_type' => ['nullable', Rule::in(array_keys(Beneficiary::FARM_TYPES))],
            'is_organic' => ['nullable', 'boolean'],
            'is_arb' => ['nullable', 'boolean'],
            'within_ancestral_domain' => ['nullable', 'boolean'],
            'tenure' => ['nullable', Rule::in(array_keys(Beneficiary::TENURES))],
            'ownership_document' => ['nullable', Rule::in(array_keys(Beneficiary::OWNERSHIP_DOCUMENTS))],
        ];
    }

    /** @return array<string, string> */
    protected function beneficiaryMessages(): array
    {
        return [
            'birthdate.before_or_equal' => 'Applicant must be at least 18 years old.',
            'contact_number.regex' => 'Use the format 09XX-XXX-XXXX.',
            'barangay_id.required' => 'Select a barangay.',
            'sitio.required' => 'Enter the sitio or purok.',
            'farm_area_ha.*' => 'Enter the farm area in hectares, e.g. 1.5.',
            'farm_latitude.required_with' => "Enter the farm's GPS location (latitude and longitude).",
            'farm_longitude.required_with' => "Enter the farm's GPS location (latitude and longitude).",
            'sex.*' => 'Choose Male or Female.',
            'civil_status.*' => 'Choose a civil status from the list.',
            'religion.*' => 'Choose a religion from the list.',
            'education.*' => 'Choose the highest formal education from the list.',
            'livelihood.*' => 'Choose Farmer, Farm Worker, Fisher or Agri-Youth.',
            'farm_type.*' => 'Choose a farm type from the list.',
            'tenure.*' => 'Choose the type of ownership or tenure.',
            'ownership_document.*' => 'Choose the proof of land ownership from the list.',
            'name_extension.max' => 'Write the extension name only, e.g. Jr. or III.',
        ];
    }

    /** RSBSA numbers are unique across all profiles, archived ones included, ignoring case. */
    protected function rsbsaNumberTaken(string $number, ?int $exceptId = null): bool
    {
        return Beneficiary::withTrashed()
            ->when($exceptId, fn ($query) => $query->whereKeyNot($exceptId))
            ->whereRaw('LOWER(TRIM(rsbsa_number)) = ?', [mb_strtolower($number)])
            ->exists();
    }

    /** Trims name fields so " JUAN " and "Juan" are treated alike. */
    protected function trimNames(): void
    {
        $this->merge(collect(['first_name', 'middle_name', 'last_name', 'house_no', 'street', 'sitio'])
            ->filter(fn (string $key) => is_string($this->input($key)))
            ->mapWithKeys(fn (string $key) => [$key => trim(preg_replace('/\s+/', ' ', $this->input($key)))])
            ->all());
    }
}
