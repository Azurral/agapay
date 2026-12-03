<?php

namespace App\Http\Requests;

use App\Models\Beneficiary;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * New Request (group, Dec 3): the intervention is typed as the farmers say it; one form files for one farmer or for
 * many (an organization), each getting their own request; any farmer may ask, and one not in AGAPAY yet is typed in;
 * photos show that the request is needed.
 */
class AssistanceRequestRequest extends FormRequest
{
    public const MAX_PHOTOS = 5;

    public const MAX_FARMERS = 50;

    protected function prepareForValidation(): void
    {
        $squish = fn ($value) => is_string($value) ? Beneficiary::squish($value) : $value;
        $farmers = collect(is_array($this->input('farmers')) ? $this->input('farmers') : [])
            ->filter(fn ($row) => is_array($row))
            // A row left empty in the form is not a farmer.
            ->reject(fn (array $row) => collect($row)->except(['quantity'])->filter(fn ($v) => is_scalar($v) && trim((string) $v) !== '')->isEmpty())
            ->map(fn (array $row) => array_map($squish, $row))
            ->values()->all();

        $this->merge([
            'farmers' => $farmers,
            'requested_item' => $squish($this->input('requested_item')),
            'organization' => $squish($this->input('organization')),
            'reason' => $squish($this->input('reason')),
        ]);
    }

    public function rules(): array
    {
        $new = 'required_without:farmers.*.beneficiary_id';

        return [
            'requested_item' => ['required', 'string', 'max:150'],
            'organization' => ['nullable', 'string', 'max:150'],
            'reason' => ['nullable', 'string', 'max:500'],
            'farmers' => ['required', 'array', 'min:1', 'max:'.self::MAX_FARMERS],
            // A name typed in the search but not chosen from the results.
            'farmers.*.beneficiary_id' => ['required_with:farmers.*.query', 'nullable', 'integer', Rule::exists('beneficiaries', 'id')->whereNull('deleted_at')],
            'farmers.*.query' => ['nullable', 'string', 'max:100'],
            // A farmer not in AGAPAY yet (not on RSBSA or DA's list): any farmer may ask.
            'farmers.*.first_name' => [$new, 'nullable', 'string', 'max:100'],
            'farmers.*.middle_name' => ['nullable', 'string', 'max:100'],
            'farmers.*.last_name' => [$new, 'nullable', 'string', 'max:100'],
            'farmers.*.birthdate' => [$new, 'nullable', 'date', 'before:today', 'after:1900-01-01'],
            'farmers.*.barangay_id' => [$new, 'nullable', 'integer', Rule::exists('barangays', 'id')],
            'farmers.*.contact_number' => ['nullable', 'string', 'max:20'],
            'farmers.*.quantity' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'photos' => ['required', 'array', 'min:1', 'max:'.self::MAX_PHOTOS],
            'photos.*' => ['file', 'mimes:jpg,jpeg,png', 'max:8192'],
            // "accepted" is implicit (runs even when empty), so it only applies when a new farmer is typed in.
            'consent' => $this->hasNewFarmer() ? ['required', 'accepted'] : ['nullable'],
        ];
    }

    public function messages(): array
    {
        return [
            'requested_item.required' => 'Type what the farmers are asking for, e.g. Rice seeds.',
            'requested_item.max' => 'Keep what is asked for under 150 characters.',
            'farmers.required' => 'Add at least one farmer.',
            'farmers.min' => 'Add at least one farmer.',
            'farmers.max' => 'File up to '.self::MAX_FARMERS.' farmers at a time.',
            'farmers.*.beneficiary_id.*' => 'Choose the farmer from the search results, or type them in as a new farmer.',
            'farmers.*.first_name.required_without' => "Type the new farmer's first name.",
            'farmers.*.last_name.required_without' => "Type the new farmer's last name.",
            'farmers.*.birthdate.required_without' => "Enter the new farmer's birthdate.",
            'farmers.*.birthdate.*' => 'Enter a real birthdate.',
            'farmers.*.barangay_id.*' => "Choose the new farmer's barangay.",
            'farmers.*.contact_number.max' => 'Keep the contact number under 20 characters.',
            'farmers.*.quantity.*' => 'Enter the quantity as a number, e.g. 2.',
            'reason.max' => 'Keep the reason under 500 characters.',
            'photos.required' => 'Attach at least one photo showing why the farmers need it.',
            'photos.min' => 'Attach at least one photo showing why the farmers need it.',
            'photos.max' => 'Attach up to '.self::MAX_PHOTOS.' photos.',
            'photos.*.mimes' => 'Attach photos as JPG or PNG.',
            'photos.*.max' => 'Each photo must be 8 MB or smaller.',
            'consent.*' => 'Confirm that the new farmers agreed to have their details kept in AGAPAY.',
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $seen = [];
            $scope = $this->user()?->barangayScope();
            foreach ($this->input('farmers', []) as $i => $row) {
                if ($validator->errors()->has("farmers.{$i}.beneficiary_id")) {
                    continue;
                }
                if ($id = $row['beneficiary_id'] ?? null) {
                    // Found through the barangay scope: a barangay secretary files for their own farmers only.
                    $farmer = Beneficiary::find((int) $id);
                    $problem = match (true) {
                        $farmer === null => 'Choose the farmer from the search results.',
                        isset($seen[$farmer->id]) => "{$farmer->fullName()} is on the list twice.",
                        default => $farmer->unverifiedReason(),
                    };
                    if ($problem) {
                        $validator->errors()->add("farmers.{$i}.beneficiary_id", $problem);
                    }
                    $seen[$farmer?->id] = true;
                } elseif ($scope !== null && (int) ($row['barangay_id'] ?? 0) !== $scope) {
                    $validator->errors()->add("farmers.{$i}.barangay_id", 'Add farmers of your own barangay only.');
                }
            }
        }];
    }

    public function hasNewFarmer(): bool
    {
        return collect($this->input('farmers', []))->contains(fn ($row) => is_array($row) && empty($row['beneficiary_id']) && ! empty($row['first_name']));
    }

    /** @return list<UploadedFile> */
    public function photoUploads(): array
    {
        return array_values(array_filter((array) $this->file('photos', []), fn ($file) => $file instanceof UploadedFile && $file->isValid()));
    }
}
