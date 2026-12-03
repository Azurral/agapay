<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateBeneficiaryRequest;
use App\Models\Barangay;
use App\Models\Beneficiary;
use App\Models\DistributionCycle;
use App\Models\InterventionRecord;
use App\Models\Role;
use App\Services\AuditLogger;
use App\Support\RsbsaSlip;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class BeneficiaryController extends Controller
{
    public function index(Request $request): View
    {
        $name = mb_substr($request->queryText('name'), 0, 100);
        $rsbsa = mb_substr($request->queryText('rsbsa'), 0, 50);
        $barangay = ctype_digit($request->queryText('barangay')) ? (int) $request->queryText('barangay') : null;
        $interventionId = ctype_digit($request->queryText('intervention')) ? (int) $request->queryText('intervention') : null;

        $beneficiaries = Beneficiary::forTable()
            ->when($name !== '', fn ($q) => $q->search($name))
            ->when($rsbsa !== '', fn ($q) => $q->whereRaw("LOWER(rsbsa_number) LIKE ? ESCAPE '!'", [
                '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($rsbsa)).'%',
            ]))
            ->when($barangay, fn ($q) => $q->where('barangay_id', $barangay))
            ->when($interventionId, fn ($q) => $q->whereHas('interventionRecords', fn ($r) => $r->where('intervention_id', $interventionId)))
            ->orderBy('last_name')->orderBy('first_name')->orderBy('id')
            ->paginate(15)->withQueryString();
        // The profile's Back button returns to this page of the list, with the same filters (group, Dec 3).
        $request->session()->put('beneficiaries.list_url', $request->fullUrl());

        return view('beneficiaries.index', [
            'beneficiaries' => $beneficiaries,
            'barangays' => Barangay::orderBy('name')->pluck('name', 'id'),
            'interventionOptions' => InterventionRecordController::interventionOptions(),
        ]);
    }

    /** The farmer's profile filled into the RSBSA Enrollment Form layout (manuscript Appendix B), as a PDF. */
    public function rsbsaForm(Beneficiary $beneficiary): Response
    {
        return Pdf::loadView('beneficiaries.rsbsa-form', ['beneficiary' => $beneficiary->load('barangay')])->setPaper('a4', 'portrait')
            ->stream('RSBSA-Enrollment-Form-'.str($beneficiary->fullName())->slug().'.pdf');
    }

    /** RSBSA Updating Slip A (personal information) or B (farm parcel), filled from the profile's last change. */
    public function rsbsaSlip(Beneficiary $beneficiary, string $kind): Response
    {
        $slip = RsbsaSlip::build($beneficiary->load('barangay'), $kind);

        return Pdf::loadView('beneficiaries.rsbsa-slip', ['slip' => $slip, 'kind' => $kind])->setPaper('a4', 'portrait')
            ->stream('RSBSA-Updating-Slip-'.strtoupper($kind).'-'.str($beneficiary->fullName())->slug().'.pdf');
    }

    public function show(Request $request, Beneficiary $beneficiary): View
    {
        $user = $request->user();

        $records = $beneficiary->interventionRecords()->with(['intervention', 'cycle'])
            ->orderByDesc('distribution_cycle_id')->orderByDesc('id')->get();
        $others = $beneficiary->otherHouseholdMembers();
        $cycle = DistributionCycle::current();
        $claimable = $records->filter(fn (InterventionRecord $r) => ! $r->isClaimed()
            && in_array($r->validation_status, InterventionRecord::CLAIMABLE, true)
            && ($beneficiary->rsbsa_number || ! $r->intervention->requiresRsbsa()))->values();
        // The banner's claim check covers every cycle Process Claim offers, the current one first.
        $cycleIds = $claimable->pluck('distribution_cycle_id')->push($cycle?->id)->filter()->unique()->values();

        return view('beneficiaries.show', [
            'beneficiary' => $beneficiary->load(['barangay:id,name', 'household']),
            'others' => $others,
            'records' => $records,
            'claimable' => $claimable,
            'currentCycleId' => $cycle?->id,
            'householdClaim' => $cycleIds->isNotEmpty() && $others->isNotEmpty()
                ? InterventionRecord::with(['beneficiary', 'intervention', 'cycle'])
                    ->whereIn('beneficiary_id', $others->pluck('id'))
                    ->whereIn('distribution_cycle_id', $cycleIds)
                    ->where('claim_status', InterventionRecord::CLAIM_CLAIMED)
                    ->orderByRaw('CASE WHEN distribution_cycle_id = ? THEN 0 ELSE 1 END', [$cycle?->id ?? 0])
                    ->latest('date_distributed')->latest('id')->first()
                : null,
            // 430:1461 is the only Data Encoder profile frame, so encoders always edit;
            // Agri Techs view the profile; Administrators process claims (329:2822).
            'variant' => match (true) {
                in_array($user->role?->slug, [Role::ENCODER, Role::AGRITECH_ENCODER], true) && $user->can('beneficiaries.manage') => 'edit',
                $user->role?->slug === Role::AGRITECH => 'view',
                default => 'claim',
            },
            'barangays' => Barangay::orderBy('name')->get(['id', 'name']),
            'backUrl' => $user->can('beneficiaries.manage') ? $request->session()->get('beneficiaries.list_url', route('beneficiaries.index')) : null,
        ]);
    }

    public function update(UpdateBeneficiaryRequest $request, Beneficiary $beneficiary): RedirectResponse
    {
        $old = $beneficiary->only(['rsbsa_number']);
        $beneficiary->fill($request->validated());
        $beneficiary->rsbsa_number = $request->validated('rsbsa_number') ?: null;
        $beneficiary->updated_by = $request->user()->id;
        // Saving the profile is how an encoder resolves an item in their encoding queue.
        $beneficiary->encoding_issue = null;

        // A first number gets its own audit entry, so the trail shows when the farmer joined the RSBSA.
        $recordsNumber = ! $old['rsbsa_number'] && $beneficiary->rsbsa_number;

        try {
            DB::transaction(function () use ($beneficiary, $recordsNumber, $old) {
                $beneficiary->save();

                if ($recordsNumber) {
                    AuditLogger::record('Recorded RSBSA Number', $beneficiary, null, $old, $beneficiary->only(array_keys($old)));
                }
            });
        } catch (UniqueConstraintViolationException $e) {
            if (! Beneficiary::isRsbsaClash($e)) {
                throw $e;
            }

            // Someone saved the same number after this form passed validation.
            return back()->withInput()->withErrors(['rsbsa_number' => "RSBSA No. {$beneficiary->rsbsa_number} is already used by another profile."]);
        }

        return redirect()->route('beneficiaries.show', $beneficiary)->with('status', 'Profile saved.');
    }
}
