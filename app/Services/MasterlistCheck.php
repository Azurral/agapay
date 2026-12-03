<?php

namespace App\Services;

use App\Exceptions\InterventionRuleViolation;
use App\Models\AssistanceRequest;
use App\Models\Beneficiary;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * DA's masterlist decides the requests waiting at DA (group, Dec 2). When DA uploads it, a farmer on the list is
 * approved and one who is not is denied, with the file named in the reason. A farmer is on the list when the RSBSA No.
 * matches, or else the full name and birthdate. Requests still at OMAG or LGU are left alone.
 */
class MasterlistCheck
{
    public function __construct(private readonly RequestWorkflow $workflow) {}

    /** Only DA's own upload decides its requests; OMAG's Administrator importing a list does not. */
    public function applies(User $actor): bool
    {
        return $actor->office() === Role::OFFICE_DA && $actor->hasPermission('requests.decide');
    }

    /**
     * The requests waiting at DA, split by whether the farmer is on this list; null when the upload decides nothing.
     *
     * @return array{listed: Collection<int, AssistanceRequest>, missing: Collection<int, AssistanceRequest>}|null
     */
    public function preview(ImportBatch $batch, User $actor): ?array
    {
        if (! $this->applies($actor)) {
            return null;
        }
        [$rsbsa, $people, $farmers] = $this->listed($batch);
        [$listed, $missing] = $this->waiting($actor)->partition(fn (AssistanceRequest $request) => $this->onList($request->beneficiary, $rsbsa, $people, $farmers));

        return ['listed' => $listed->values(), 'missing' => $missing->values()];
    }

    /**
     * Approves the listed farmers' requests and denies the rest. A listed request that cannot be given (no cycle, or the
     * farmer already has the program) stays with DA, with the reason.
     *
     * @return array{approved: int, denied: int, left: list<string>}|null
     */
    public function run(ImportBatch $batch, User $actor): ?array
    {
        $split = $this->preview($batch, $actor);
        if ($split === null) {
            return null;
        }
        $file = $batch->original_name.', uploaded '.now()->format('M j, Y');
        $result = ['approved' => 0, 'denied' => 0, 'left' => []];

        foreach ($split['listed'] as $request) {
            try {
                $this->workflow->decide($request, $actor, true, "On DA's masterlist ({$file}).");
                $result['approved']++;
            } catch (InterventionRuleViolation|ValidationException $e) {
                $why = $e instanceof ValidationException ? collect($e->errors())->flatten()->first() : $e->getMessage();
                $result['left'][] = $request->auditRecordLabel().': '.$why;
            }
        }
        foreach ($split['missing'] as $request) {
            try {
                $this->workflow->decide($request, $actor, false, "Not on DA's masterlist ({$file}).");
                $result['denied']++;
            } catch (InterventionRuleViolation $e) {
                $result['left'][] = $request->auditRecordLabel().': '.$e->getMessage();
            }
        }

        return $result;
    }

    /** @return Collection<int, AssistanceRequest> */
    private function waiting(User $actor): Collection
    {
        return AssistanceRequest::with(['beneficiary', 'intervention', 'steps'])
            ->where('status', AssistanceRequest::WITH_DA)->orderBy('id')->get()
            ->filter(fn (AssistanceRequest $request) => $request->beneficiary && $request->isTurnOf($actor));
    }

    /**
     * @return array{0: array<string, true>, 1: array<string, true>, 2: array<int, true>} RSBSA numbers, name + birthdate
     *                                                                                    keys, and the farmers the upload matched
     */
    private function listed(ImportBatch $batch): array
    {
        $rsbsa = $people = $farmers = [];
        // An RSBSA No. on the list counts even on a row the import itself left out (say, the name differs from AGAPAY's).
        $batch->rows()->select(['id', 'status', 'data', 'beneficiary_id'])->lazyById()
            ->each(function (ImportRow $row) use (&$rsbsa, &$people, &$farmers) {
                $data = $row->data ?? [];
                if ($number = self::number($data['rsbsa_number'] ?? null)) {
                    $rsbsa[$number] = true;
                }
                if ($row->status === ImportRow::UNREADABLE) {
                    return;
                }
                // The farmer the import itself matched (a farmer OMAG added, found on DA's Final List by name).
                foreach ([$data['matched_id'] ?? null, $data['beneficiary_id'] ?? null, $row->beneficiary_id] as $id) {
                    if ($id) {
                        $farmers[(int) $id] = true;
                    }
                }
                foreach (self::person($data['first_name'] ?? null, $data['middle_name'] ?? null, $data['last_name'] ?? null, $data['birthdate'] ?? null) as $key) {
                    $people[$key] = true;
                }
            });

        return [$rsbsa, $people, $farmers];
    }

    private function onList(Beneficiary $farmer, array $rsbsa, array $people, array $farmers): bool
    {
        $number = self::number($farmer->rsbsa_number);
        $keys = self::person($farmer->first_name, $farmer->middle_name, $farmer->last_name, $farmer->birthdate?->toDateString());

        return isset($farmers[$farmer->id]) || ($number && isset($rsbsa[$number])) || array_intersect_key(array_flip($keys), $people) !== [];
    }

    private static function number(?string $rsbsa): ?string
    {
        $rsbsa = mb_strtolower(preg_replace('/\s+/', '', (string) $rsbsa));

        return $rsbsa === '' || Beneficiary::isNoRsbsa($rsbsa) ? null : $rsbsa;
    }

    /**
     * The name with spaces, dots and case ignored ("Ana Dela Cruz" = "ANA DELA  CRUZ"), with and without the middle
     * name (a list may leave it out), each with the birthdate.
     *
     * @return list<string>
     */
    private static function person(?string $first, ?string $middle, ?string $last, ?string $birthdate): array
    {
        $plain = fn (string $name) => mb_strtolower(preg_replace('/[^\p{L}]+/u', '', $name));
        if (! $birthdate || $plain("{$first}{$last}") === '') {
            return [];
        }
        $date = '|'.substr($birthdate, 0, 10);

        return array_values(array_unique([$plain("{$first}{$middle}{$last}").$date, $plain("{$first}{$last}").$date]));
    }
}
