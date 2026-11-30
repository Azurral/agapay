<?php

namespace App\Http\Controllers;

use App\Models\AssistanceRequest;
use App\Models\Barangay;
use App\Models\Beneficiary;
use App\Models\Disaster;
use App\Models\Intervention;
use App\Models\InterventionRecord;
use App\Models\Role;
use App\Services\AssistanceRequestStats;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InterventionController extends Controller
{
    /** The programs each department offers (active ones), instead of links to the lists already in the menu. */
    public function index(): View
    {
        return view('interventions.index', [
            'programs' => Intervention::active()->orderBy('name')->get()->groupBy('source'),
        ]);
    }

    /** Figma 344:236 / 344:531: archived records of one source, newest deletion first. */
    public function archived(Request $request, string $source): View
    {
        $q = mb_substr($request->queryText('q'), 0, 100);

        return view('interventions.archived', [
            'source' => $source,
            'records' => InterventionRecord::onlyTrashed()
                ->ofSource($source)
                ->with(['beneficiary', 'intervention', 'cycle', 'deleter:id,username'])
                ->when($q !== '', fn (Builder $query) => $query->whereHas('beneficiary', fn (Builder $b) => $b->search($q)))
                ->orderByDesc('deleted_at')->orderByDesc('id')
                ->paginate(15)->withQueryString(),
        ]);
    }

    public function list(Request $request, string $source): View
    {
        // The LGU page opens on every farmer (municipal list); its program records are the second tab.
        if ($source === Intervention::SOURCE_LGU && $request->queryText('tab') === 'requests') {
            return $this->lguRequests($request);
        }
        if ($source === Intervention::SOURCE_LGU && $request->queryText('tab') !== 'records') {
            return $this->lguBeneficiaries($request);
        }

        $interventions = Intervention::where('source', $source)->orderBy('name')->pluck('name', 'id');
        $interventionId = ctype_digit($request->queryText('intervention')) ? (int) $request->queryText('intervention') : null;
        // "All goods" / "All cash" (panel: a filter for goods or cash).
        $kind = in_array($request->queryText('intervention'), array_keys(Intervention::KINDS), true) ? $request->queryText('intervention') : null;
        $barangayId = ctype_digit($request->queryText('barangay')) ? (int) $request->queryText('barangay') : null;
        $name = mb_substr($request->queryText('name'), 0, 100);
        $rsbsa = mb_substr($request->queryText('rsbsa'), 0, 50);
        // The claim list shows only claimable (Eligible) records; OFW, Bedridden, Deceased, Inactive, Relocated and
        // Duplicate ones leave it by themselves and are found under Validation: Not claimable.
        $show = in_array($request->queryText('show'), ['not', 'all'], true) ? $request->queryText('show') : 'claimable';

        $records = InterventionRecord::query()
            ->ofSource($source)
            ->with(['beneficiary.barangay:id,name', 'intervention', 'cycle', 'pendingProof'])
            // Records of archived beneficiaries stay out of the working lists.
            ->whereIn('beneficiary_id', Beneficiary::select('id'))
            ->when($name !== '', fn (Builder $q) => $q->whereHas('beneficiary', fn (Builder $b) => $b->search($name)))
            ->when($rsbsa !== '', fn (Builder $q) => $q->whereHas('beneficiary', fn (Builder $b) => $b->whereRaw(
                "LOWER(rsbsa_number) LIKE ? ESCAPE '!'", ['%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($rsbsa)).'%']
            )))
            ->when($barangayId, fn (Builder $q) => $q->whereHas('beneficiary', fn (Builder $b) => $b->where('barangay_id', $barangayId)))
            ->when($interventionId, fn (Builder $q) => $q->where('intervention_id', $interventionId))
            ->when($kind, fn (Builder $q) => $q->whereIn('intervention_id', Intervention::where('kind', $kind)->select('id')))
            ->when($show === 'claimable', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->whereIn('validation_status', InterventionRecord::CLAIMABLE)->orWhere('claim_status', InterventionRecord::CLAIM_CLAIMED)))
            ->when($show === 'not', fn (Builder $q) => $q->whereIn('validation_status', InterventionRecord::notClaimable())
                ->where('claim_status', '!=', InterventionRecord::CLAIM_CLAIMED))
            ->orderByDesc('distribution_cycle_id')->orderBy('id')
            ->paginate(15)->withQueryString();

        $user = $request->user();

        return view('interventions.list', [
            'source' => $source,
            'records' => $records,
            'interventions' => $interventions,
            'barangays' => Barangay::orderBy('name')->pluck('name', 'id'),
            // Figma: the Administrator sees read-only chips and archives; others work the dropdowns.
            'variant' => $user->role?->slug === Role::ADMIN ? 'chips' : 'dropdowns',
            'canArchive' => $user->role?->slug === Role::ADMIN && $user->can('interventions.archive'),
        ]);
    }

    /**
     * LGU Beneficiaries: the farmers who requested an LGU program and got it (group, Nov 30: "those who requested
     * only"), with their address, farm area and number of crisis reports. Requests still on their way are on Requests.
     */
    private function lguBeneficiaries(Request $request): View
    {
        $name = mb_substr($request->queryText('name'), 0, 100);
        $barangayId = ctype_digit($request->queryText('barangay')) ? (int) $request->queryText('barangay') : null;
        // RSBSA monitoring: who already has a number, and who OMAG still has to follow up.
        $rsbsa = in_array($request->queryText('rsbsa'), ['with', 'none'], true) ? $request->queryText('rsbsa') : '';

        $filtered = Beneficiary::query()
            ->whereIn('id', AssistanceRequest::where('status', AssistanceRequest::APPROVED)
                ->whereIn('intervention_id', Intervention::where('source', Intervention::SOURCE_LGU)->select('id'))->select('beneficiary_id'))
            ->when($name !== '', fn (Builder $q) => $q->search($name))
            ->when($barangayId, fn (Builder $q) => $q->where('barangay_id', $barangayId));

        return view('interventions.lgu-beneficiaries', [
            'beneficiaries' => (clone $filtered)
                ->with('barangay:id,name')
                ->withCount('damageReports')
                ->when($rsbsa === 'with', fn (Builder $q) => $q->whereNotNull('rsbsa_number'))
                ->when($rsbsa === 'none', fn (Builder $q) => $q->whereNull('rsbsa_number'))
                ->orderBy('last_name')->orderBy('first_name')->orderBy('id')
                ->paginate(15)->withQueryString(),
            'barangays' => Barangay::orderBy('name')->pluck('name', 'id'),
            'withoutRsbsa' => (clone $filtered)->whereNull('rsbsa_number')->count(),
        ]);
    }

    /**
     * The Requests tab's filters from the query string (crisis, status, program).
     *
     * @return array{disaster: int|null, status: string|null, intervention: int|null}
     */
    public static function requestFilters(Request $request): array
    {
        $id = fn (string $key) => ctype_digit($request->queryText($key)) ? (int) $request->queryText($key) : null;
        $status = $request->queryText('status');

        return [
            'disaster' => $id('disaster'),
            'status' => array_key_exists($status, AssistanceRequest::STATUSES) ? $status : null,
            'intervention' => $id('intervention'),
        ];
    }

    /** LGU Requests tab: how many farmers asked for help, by barangay, sitio/purok, crisis and crop, plus the requests to decide. */
    private function lguRequests(Request $request): View
    {
        $filters = self::requestFilters($request);

        return view('interventions.lgu-requests', [
            'filters' => $filters,
            'stats' => app(AssistanceRequestStats::class)->build($filters),
            'requests' => AssistanceRequestStats::query($filters)
                ->with(['beneficiary.barangay:id,name', 'intervention', 'disaster:id,name', 'record:id,claim_status', 'photos'])
                ->orderByRaw("CASE WHEN status IN ('".implode("', '", AssistanceRequest::OPEN)."') THEN 0 ELSE 1 END")->latest()->latest('id')
                ->paginate(15)->withQueryString(),
            'disasters' => Disaster::orderByDesc('occurred_on')->orderByDesc('id')->pluck('name', 'id'),
            'interventions' => Intervention::orderBy('source')->orderBy('name')->get()->mapWithKeys(fn ($i) => [$i->id => $i->sourcedName()]),
            'canDecide' => $request->user()->can('requests.decide'),
        ]);
    }
}
