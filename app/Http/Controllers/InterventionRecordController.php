<?php

namespace App\Http\Controllers;

use App\Exceptions\InsufficientStock;
use App\Exceptions\InterventionRuleViolation;
use App\Http\Requests\InterventionRecordRequest;
use App\Models\Barangay;
use App\Models\Beneficiary;
use App\Models\DistributionCycle;
use App\Models\Intervention;
use App\Models\InterventionRecord;
use App\Models\Role;
use App\Models\User;
use App\Services\ClaimService;
use App\Services\InterventionAssignment;
use Illuminate\Database\DetectsConcurrencyErrors;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use PDOException;

/**
 * "Intervention Records" (Figma 430:1603 list, 446:198 form). DA adds the records (group, Dec 3) and sees its own DA
 * programs only; OMAG keeps the list to edit and claim.
 */
class InterventionRecordController extends Controller
{
    use DetectsConcurrencyErrors;

    private const CONCURRENT_SAVE = 'Another save for this record happened at the same moment. Check the list, then try again if it is missing.';

    public function __construct(private readonly InterventionAssignment $assignment, private readonly ClaimService $claims) {}

    public function index(Request $request): View
    {
        $name = mb_substr($request->queryText('name'), 0, 100);
        $rsbsa = mb_substr($request->queryText('rsbsa'), 0, 50);
        $interventionId = ctype_digit($request->queryText('intervention')) ? (int) $request->queryText('intervention') : null;
        $barangayId = ctype_digit($request->queryText('barangay')) ? (int) $request->queryText('barangay') : null;
        $sources = self::sourcesFor($request->user());

        return view('intervention-records.index', [
            'records' => InterventionRecord::with(['beneficiary.barangay:id,name', 'intervention', 'cycle'])
                ->whereIn('beneficiary_id', Beneficiary::select('id')->when($barangayId, fn (Builder $b) => $b->where('barangay_id', $barangayId)))
                ->whereHas('intervention', fn (Builder $i) => $i->whereIn('source', $sources))
                ->when($name !== '', fn (Builder $q) => $q->whereHas('beneficiary', fn (Builder $b) => $b->search($name)))
                ->when($rsbsa !== '', fn (Builder $q) => $q->whereHas('beneficiary', fn (Builder $b) => $b->whereRaw(
                    "LOWER(rsbsa_number) LIKE ? ESCAPE '!'", ['%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($rsbsa)).'%']
                )))
                ->when($interventionId, fn (Builder $q) => $q->where('intervention_id', $interventionId))
                ->orderByDesc('distribution_cycle_id')->orderBy('id')
                ->paginate(15)->withQueryString(),
            'interventionOptions' => self::interventionOptions($sources),
            'barangays' => Barangay::orderBy('name')->pluck('name', 'id')->all(),
        ]);
    }

    public function create(Request $request): View
    {
        return $this->form(null, $request->user());
    }

    public function edit(Request $request, InterventionRecord $record): View
    {
        $this->authorizeSource($request->user(), $record);

        return $this->form($record->load(['beneficiary.barangay', 'intervention', 'cycle']), $request->user());
    }

    public function store(InterventionRecordRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $stage = 'intervention_id';

        try {
            DB::transaction(function () use ($data, $request, &$stage) {
                $record = $this->assignment->assign(
                    Beneficiary::findOrFail($data['beneficiary_id']),
                    Intervention::findOrFail($data['intervention_id']),
                    DistributionCycle::findOrFail($data['distribution_cycle_id']),
                    ['quantity' => $data['quantity'] ?? null],
                    $request->user(),
                );

                if ($request->wantsDistributed()) {
                    $stage = 'distribution_status';
                    $this->claims->claim($record, $request->user(), ['date_distributed' => $data['date_distributed']], historical: true);
                }
            });
        } catch (InsufficientStock $e) {
            return back()->withInput()->withErrors(['quantity' => $e->getMessage()]);
        } catch (InterventionRuleViolation $e) {
            return back()->withInput()->withErrors([$stage => $e->getMessage()]);
        } catch (PDOException $e) {   // QueryException, or DeadlockException from a nested transaction
            if (! $this->causedByConcurrencyError($e)) {
                throw $e;
            }

            return back()->withInput()->withErrors(['intervention_id' => self::CONCURRENT_SAVE]);
        }

        return redirect()->route('intervention-records.index')->with('status', 'Intervention record saved.');
    }

    public function update(InterventionRecordRequest $request, InterventionRecord $record): RedirectResponse
    {
        $this->authorizeSource($request->user(), $record);
        $data = $request->validated();
        $stage = 'distribution_status';

        try {
            DB::transaction(function () use ($data, $request, $record, &$stage) {
                // Unclaim before moving it; claim after, so the rules see the final intervention and cycle.
                if (! $request->wantsDistributed() && $record->isClaimed()) {
                    $record = $this->claims->unclaim($record, $request->user());
                }

                $stage = 'intervention_id';
                $record = $this->assignment->reassign($record, [
                    'quantity' => $data['quantity'] ?? null,
                    'intervention_id' => (int) $data['intervention_id'],
                    'distribution_cycle_id' => (int) $data['distribution_cycle_id'],
                    'date_distributed' => $record->isClaimed() ? $data['date_distributed'] : null,
                ], $request->user());

                $stage = 'distribution_status';
                if ($request->wantsDistributed() && ! $record->isClaimed()) {
                    $this->claims->claim($record, $request->user(), ['date_distributed' => $data['date_distributed']], historical: true);
                }
            });
        } catch (InsufficientStock $e) {
            return back()->withInput()->withErrors(['quantity' => $e->getMessage()]);
        } catch (InterventionRuleViolation $e) {
            return back()->withInput()->withErrors([$stage => $e->getMessage()]);
        } catch (PDOException $e) {   // QueryException, or DeadlockException from a nested transaction
            if (! $this->causedByConcurrencyError($e)) {
                throw $e;
            }

            return back()->withInput()->withErrors(['intervention_id' => self::CONCURRENT_SAVE]);
        }

        return redirect()->route('intervention-records.index')->with('status', 'Intervention record saved.');
    }

    /** The programs an account keeps records of: DA its own DA programs, OMAG both. @return list<string> */
    public static function sourcesFor(User $user): array
    {
        return $user->office() === Role::OFFICE_DA ? [Intervention::SOURCE_DA] : Intervention::SOURCES;
    }

    private function authorizeSource(User $user, InterventionRecord $record): void
    {
        abort_unless(in_array($record->intervention?->source, self::sourcesFor($user), true), 403);
    }

    /**
     * @param  list<string>  $sources
     * @return array<int, string> id => "DA - Certified Rice Seeds"
     */
    public static function interventionOptions(array $sources = Intervention::SOURCES): array
    {
        return Intervention::whereIn('source', $sources)->orderBy('source')->orderBy('name')->get()
            ->mapWithKeys(fn (Intervention $i) => [$i->id => "{$i->sourceLabel()} - {$i->name}"])->all();
    }

    private function form(?InterventionRecord $record, User $user): View
    {
        return view('intervention-records.form', [
            'record' => $record,
            'sources' => self::sourcesFor($user),
            // A record of a program deactivated since keeps showing its program, marked inactive.
            'interventions' => Intervention::active()->whereIn('source', self::sourcesFor($user))->orderBy('name')->get(['id', 'source', 'name'])
                ->when($record?->intervention && ! $record->intervention->is_active, fn ($list) => $list->push(
                    $record->intervention->replicate()->forceFill(['id' => $record->intervention->id, 'name' => $record->intervention->name.' (inactive)'])
                )),
            'cycles' => DistributionCycle::orderByDesc('schedule_date')->orderByDesc('id')->get(['id', 'code', 'label']),
            'currentCycleId' => DistributionCycle::current()?->id,
        ]);
    }
}
