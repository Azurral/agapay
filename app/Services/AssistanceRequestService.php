<?php

namespace App\Services;

use App\Exceptions\InterventionRuleViolation;
use App\Models\AssistanceRequest;
use App\Models\Barangay;
use App\Models\Beneficiary;
use App\Models\DamagePhoto;
use App\Models\DistributionCycle;
use App\Models\Intervention;
use App\Models\User;
use App\Support\PhotoGps;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Files assistance requests and records the decision on them. */
final class AssistanceRequestService
{
    public function __construct(private readonly InterventionAssignment $assignment) {}

    /**
     * Files one request per farmer (group, Dec 3: an organization files for many at once). A farmer not in AGAPAY yet
     * gets a basic profile, marked as added through a request; the typed intervention is linked to the program of that
     * name, if any, and OMAG names the program otherwise when it sends the request on. The photos are kept once and
     * shown on every request filed with them.
     *
     * @param  array{requested_item: string, organization?: ?string, reason?: ?string, farmers: list<array<string, mixed>>}  $data
     * @param  list<UploadedFile>  $photos
     * @return Collection<int, AssistanceRequest>
     */
    public function file(array $data, User $actor, array $photos = []): Collection
    {
        $stored = [];

        try {
            return DB::transaction(function () use ($data, $actor, $photos, &$stored) {
                $kept = [];
                foreach ($photos as $photo) {
                    $stored[] = $path = $photo->store('request-photos', DamagePhoto::disk());
                    $kept[] = [
                        'path' => $path,
                        'original_name' => mb_substr($photo->getClientOriginalName() ?: 'photo.jpg', 0, 255),
                        'size' => (int) $photo->getSize(),
                        'taken_at' => PhotoGps::takenAt($photo->getRealPath() ?: $photo->getPathname()),
                    ];
                }
                $program = self::programFor($data['requested_item']);
                $batch = (string) Str::uuid();

                return collect($data['farmers'])->map(function (array $row) use ($data, $actor, $program, $batch, $kept) {
                    $request = AssistanceRequest::create([
                        'beneficiary_id' => $this->farmer($row, $actor)->id,
                        'intervention_id' => $program?->id,
                        'requested_item' => $data['requested_item'],
                        'organization' => $data['organization'] ?? null,
                        'batch' => $batch,
                        'quantity' => ($row['quantity'] ?? null) === '' ? null : ($row['quantity'] ?? null),
                        'reason' => $data['reason'] ?? null,
                        'status' => AssistanceRequest::PENDING,
                        'created_by' => $actor->id,
                    ]);
                    foreach ($kept as $photo) {
                        $request->photos()->create($photo);
                    }

                    return $request;
                });
            });
        } catch (\Throwable $e) {
            Storage::disk(DamagePhoto::disk())->delete($stored);   // no orphaned files when the save fails

            throw $e;
        }
    }

    /** The active program named exactly as typed (capitals and spaces ignored), LGU's first since LGU is asked first. */
    public static function programFor(?string $typed): ?Intervention
    {
        $typed = mb_strtolower((string) Beneficiary::squish($typed));

        return $typed === '' ? null : Intervention::requestable()->first(fn (Intervention $p) => mb_strtolower($p->name) === $typed);
    }

    /** The farmer chosen from the search, the same person already in AGAPAY, or a new basic profile. */
    private function farmer(array $row, User $actor): Beneficiary
    {
        if ($row['beneficiary_id'] ?? null) {
            return Beneficiary::findOrFail((int) $row['beneficiary_id']);
        }
        $same = Beneficiary::query()
            ->whereRaw('LOWER(first_name) = ?', [mb_strtolower($row['first_name'])])
            ->whereRaw('LOWER(last_name) = ?', [mb_strtolower($row['last_name'])])
            ->whereDate('birthdate', $row['birthdate'])
            ->where('barangay_id', (int) $row['barangay_id'])
            ->first();
        if ($same) {
            return $same;
        }
        $barangay = Barangay::findOrFail((int) $row['barangay_id']);

        return Beneficiary::create([
            'first_name' => $row['first_name'],
            'middle_name' => $row['middle_name'] ?? null,
            'last_name' => $row['last_name'],
            'birthdate' => $row['birthdate'],
            'barangay_id' => $barangay->id,
            'address' => $barangay->name,
            'contact_number' => $row['contact_number'] ?? null,
            'source' => Beneficiary::SOURCE_REQUEST,
            // Not on RSBSA: DA programs still need an RSBSA No. or DA's masterlist; LGU programs do not.
            'rsbsa_status' => Beneficiary::RSBSA_REGISTERED,
            'verification_status' => Beneficiary::VERIFICATION_VERIFIED,
            'verified_by' => $actor->id,
            'verified_at' => now(),
            'consent_confirmed_at' => now(),
            'consent_confirmed_by' => $actor->id,
            'created_by' => $actor->id,
        ]);
    }

    /**
     * Approval gives the farmer the program in the current cycle; the usual program rules (DA needs an RSBSA No.,
     * one record per program and cycle) still apply, and a refusal leaves the request pending.
     */
    public function approve(AssistanceRequest $request, User $actor): AssistanceRequest
    {
        return DB::transaction(function () use ($request, $actor) {
            $request = $this->lockPending($request);
            $cycle = DistributionCycle::currentOrOpen();

            try {
                $record = $this->assignment->assign($request->beneficiary, $request->intervention, $cycle,
                    ['quantity' => $request->quantity], $actor);
            } catch (InterventionRuleViolation $e) {
                throw ValidationException::withMessages(['request' => $e->getMessage()]);
            }

            $this->decide($request, AssistanceRequest::APPROVED, null, $actor, ['intervention_record_id' => $record->id]);
            AuditLogger::record('Approved Assistance Request', $request, null, ['status' => AssistanceRequest::PENDING],
                ['status' => AssistanceRequest::APPROVED, 'cycle' => $cycle->code], $actor);

            return $request->setRelation('record', $record);
        });
    }

    public function deny(AssistanceRequest $request, string $note, User $actor): AssistanceRequest
    {
        $note = Beneficiary::squish($note);
        if ($note === null) {
            throw ValidationException::withMessages(['decision_note' => 'Say why the request is denied.']);
        }

        return DB::transaction(function () use ($request, $note, $actor) {
            $request = $this->lockPending($request);
            $this->decide($request, AssistanceRequest::DENIED, mb_substr($note, 0, 500), $actor);
            AuditLogger::record('Denied Assistance Request', $request, null, ['status' => AssistanceRequest::PENDING],
                ['status' => AssistanceRequest::DENIED, 'decision_note' => $request->decision_note], $actor);

            return $request;
        });
    }

    private function lockPending(AssistanceRequest $request): AssistanceRequest
    {
        $request = AssistanceRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
        if (! $request->isPending()) {
            throw ValidationException::withMessages(['request' => 'This request was already decided.']);
        }

        return $request;
    }

    private function decide(AssistanceRequest $request, string $status, ?string $note, User $actor, array $extra = []): void
    {
        // Saved quietly: the decision gets its own audit entry instead of a generic "Updated" one.
        $request->forceFill([
            'status' => $status, 'decision_note' => $note, 'decided_by' => $actor->id, 'decided_at' => now(), ...$extra,
        ])->saveQuietly();
    }
}
