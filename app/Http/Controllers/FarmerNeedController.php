<?php

namespace App\Http\Controllers;

use App\Exports\FarmerNeedsExport;
use App\Models\Barangay;
use App\Models\Crop;
use App\Models\FarmerNeed;
use App\Models\Intervention;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Farmer Needs Survey (Canva "OMAG > DA workflow"): OMAG records what farmers need, from its survey, walk-ins or
 * barangay meetings; the totals per need and per barangay are the input of the yearly planning workshop.
 */
class FarmerNeedController extends Controller
{
    public function index(Request $request): View
    {
        $year = $this->year($request);
        $needs = FarmerNeed::with(['barangay:id,name', 'beneficiary', 'intervention:id,source,name', 'recorder:id,username'])
            ->where('year', $year)->latest('surveyed_on')->latest('id')->get();

        return view('farmer-needs.index', [
            'year' => $year,
            'years' => collect(range((int) now()->year + 1, min((int) (FarmerNeed::min('year') ?? now()->year), (int) now()->year)))->all(),
            'needs' => $needs,
            'byNeed' => $needs->groupBy(fn (FarmerNeed $n) => $n->intervention?->sourcedName() ?? $n->need)
                ->map(fn ($group, $need) => ['need' => $need, 'entries' => $group->count(), 'barangays' => $group->pluck('barangay_id')->unique()->count(),
                    'quantity' => (float) $group->sum('quantity')])
                ->sortByDesc('entries')->values(),
            'byBarangay' => $needs->groupBy(fn (FarmerNeed $n) => $n->barangay?->name)
                ->map(fn ($group, $name) => ['barangay' => $name, 'entries' => $group->count(),
                    'top' => $group->countBy(fn (FarmerNeed $n) => $n->intervention?->name ?? $n->need)->sortDesc()->keys()->first()])
                ->sortByDesc('entries')->values(),
            'barangays' => Barangay::options(),
            'interventions' => Intervention::active()->orderBy('source')->orderBy('name')->get(['id', 'source', 'name']),
            'crops' => Crop::orderBy('name')->pluck('name'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'year' => ['required', 'integer', 'between:2020,2100'],
            'barangay_id' => ['required', 'integer', Rule::exists('barangays', 'id')],
            'beneficiary_id' => ['nullable', 'integer', Rule::exists('beneficiaries', 'id')],
            'intervention_id' => ['nullable', 'integer', Rule::exists('interventions', 'id')],
            'need' => ['required_without:intervention_id', 'nullable', 'string', 'max:255'],
            'quantity' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'crop' => ['nullable', 'string', 'max:100'],
            'source' => ['required', Rule::in(array_keys(FarmerNeed::SOURCES))],
            'surveyed_on' => ['required', 'date', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'barangay_id.*' => 'Choose the barangay.',
            'need.required_without' => 'Choose a program or write what the farmers need.',
            'quantity.*' => 'Enter the quantity as a number, e.g. 20.',
            'surveyed_on.*' => 'Enter the date of the survey (today or earlier).',
        ]);
        $data['need'] = ($data['need'] ?? null) ?: Intervention::find($data['intervention_id'])?->name;
        FarmerNeed::create([...$data, 'recorded_by' => $request->user()->id]);

        return redirect()->route('farmer-needs.index', ['year' => $data['year']])->with('status', "Need recorded: {$data['need']}.");
    }

    public function destroy(FarmerNeed $farmerNeed): RedirectResponse
    {
        $farmerNeed->delete();

        return back()->with('status', 'Entry removed.');
    }

    public function export(Request $request): BinaryFileResponse
    {
        $year = $this->year($request);

        return Excel::download(new FarmerNeedsExport($year), "Farmer-Needs-Survey-{$year}.xlsx");
    }

    private function year(Request $request): int
    {
        $year = (int) $request->query('year', now()->year);

        return $year >= 2020 && $year <= 2100 ? $year : (int) now()->year;
    }
}
