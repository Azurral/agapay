<?php

namespace App\Http\Controllers;

use App\Exports\AssistanceRequestExport;
use App\Http\Requests\AssistanceRequestRequest;
use App\Models\AssistanceRequest;
use App\Models\AssistanceRequestPhoto;
use App\Models\Barangay;
use App\Models\DamagePhoto;
use App\Models\Intervention;
use App\Services\AssistanceRequestService;
use App\Services\RequestWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Assistance requests: filed by staff for a farmer, decided by the Administrator (summary on the LGU page's Requests tab). */
class AssistanceRequestController extends Controller
{
    public function __construct(private readonly AssistanceRequestService $requests) {}

    public function create(Request $request): View
    {
        $scope = $request->user()->barangayScope();

        return view('assistance-requests.create', [
            // Suggestions while typing what is asked for; any other words are accepted too (group, Dec 3).
            'suggestions' => Intervention::requestable()->pluck('name'),
            'barangays' => Barangay::when($scope, fn ($q) => $q->whereKey($scope))->orderBy('name')->pluck('name', 'id'),
            'recent' => AssistanceRequest::with(['beneficiary', 'intervention', 'record'])
                ->where('created_by', $request->user()->id)->latest()->latest('id')->limit(8)->get(),
        ]);
    }

    public function store(AssistanceRequestRequest $request): RedirectResponse
    {
        $filed = $this->requests->file($request->safe()->except(['photos', 'consent']), $request->user(), $request->photoUploads());
        // The first step of each request's way between offices: OMAG is told to check it.
        $filed->each(fn (AssistanceRequest $one) => app(RequestWorkflow::class)->filed($one, $request->user()));

        return redirect()->route('assistance-requests.create')->with('status', $filed->count() === 1
            ? "Request filed for {$filed->first()->beneficiary->fullName()}. OMAG checks it next."
            : "{$filed->count()} requests filed for {$request->validated('requested_item')}. OMAG checks them next.");
    }

    /** A photo of the damage on a request, from the private disk (signed-in users who can see requests only). */
    public function photo(AssistanceRequest $assistanceRequest, AssistanceRequestPhoto $photo): StreamedResponse
    {
        abort_unless($photo->assistance_request_id === $assistanceRequest->id, 404);
        $disk = Storage::disk(DamagePhoto::disk());
        abort_unless($disk->exists($photo->path), 404);

        return $disk->response($photo->path, $photo->original_name, ['Cache-Control' => 'private, max-age=3600']);
    }

    public function export(Request $request): BinaryFileResponse
    {
        return Excel::download(new AssistanceRequestExport(InterventionController::requestFilters($request)),
            'agapay-requests-'.today()->format('Y-m-d').'.xlsx');
    }
}
