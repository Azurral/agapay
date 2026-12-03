<?php

namespace App\Http\Controllers;

use App\Exports\FarmerNeedsExport;
use App\Models\Barangay;
use App\Models\Beneficiary;
use App\Models\Crop;
use App\Models\FarmerNeed;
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
            // Typed needs (group, Dec 3) are the same need whatever their case or spacing.
            'byNeed' => $needs->groupBy(fn (FarmerNeed $n) => mb_strtolower((string) Beneficiary::squish($n->intervention?->sourcedName() ?? $n->need)))
                ->map(fn ($group) => ['need' => $group->sortBy('id')->first()->label(), 'entries' => $group->count(), 'barangays' => $group->pluck('barangay_id')->unique()->count(),
                    'quantity' => (float) $group->sum('quantity')])
                ->sortByDesc('entries')->values(),
            'byBarangay' => $needs->groupBy(fn (FarmerNeed $n) => $n->barangay?->name)
                ->map(fn ($group, $name) => ['barangay' => $name, 'entries' => $group->count(),
                    'top' => $group->groupBy(fn (FarmerNeed $n) => mb_strtolower((string) Beneficiary::squish($n->intervention?->name ?? $n->need)))
                        ->sortByDesc(fn ($same) => $same->count())->first()?->sortBy('id')->first()?->label(false)])
                ->sortByDesc('entries')->values(),
            'barangays' => Barangay::options(),
            'crops' => Crop::orderBy('name')->pluck('name'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'year' => ['required', 'integer', 'between:2020,2100'],
            'barangay_id' => ['required', 'integer', Rule::exists('barangays', 'id')],
            'beneficiary_id' => ['nullable', 'integer', Rule::exists('beneficiaries', 'id')],
            // Group, Dec 3: "Programs Needed" is gone; the need is written as the farmers say it.
            'need' => ['required', 'string', 'max:255'],
            'quantity' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'crop' => ['nullable', 'string', 'max:100'],
            'source' => ['required', Rule::in(array_keys(FarmerNeed::SOURCES))],
            'surveyed_on' => ['required', 'date', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'barangay_id.*' => 'Choose the barangay.',
            'need.required' => 'Write what the farmers need.',
            'need.max' => 'Keep the need under 255 characters.',
            'quantity.*' => 'Enter the quantity as a number, e.g. 20.',
            'surveyed_on.*' => 'Enter the date of the survey (today or earlier).',
        ]);
        $data['need'] = Beneficiary::squish($data['need']);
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
