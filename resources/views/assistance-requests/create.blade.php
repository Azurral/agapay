@php
    $box = 'flex h-[44px] items-center rounded-[10px] border bg-white px-[16px] text-[14px] font-bold leading-[20px]';
    $control = 'ml-[6px] h-full min-w-0 flex-1 bg-transparent font-bold outline-none placeholder:text-muted';
    $small = 'h-[38px] min-w-0 rounded-[10px] border border-field bg-white px-[10px] text-[13px] font-bold outline-none placeholder:font-medium placeholder:text-muted focus:border-brand-soft';
    $border = fn (string $field) => $errors->has($field) ? 'border-bad' : 'border-field';
    $blank = ['mode' => 'search', 'q' => '', 'beneficiary_id' => '', 'first_name' => '', 'middle_name' => '', 'last_name' => '',
        'birthdate' => '', 'barangay_id' => count($barangays) === 1 ? (string) array_key_first($barangays->all()) : '', 'contact_number' => '', 'quantity' => ''];
    // The rows sent back after a failed save, with the chosen farmers' names.
    $rows = collect(old('farmers', []))->filter(fn ($row) => is_array($row))->map(function (array $row) use ($blank) {
        $picked = ($row['beneficiary_id'] ?? null) ? \App\Models\Beneficiary::find((int) $row['beneficiary_id']) : null;

        return array_merge($blank, array_map(fn ($v) => (string) $v, $row), [
            'mode' => ($row['beneficiary_id'] ?? '') !== '' || ($row['first_name'] ?? '') === '' ? 'search' : 'new',
            'q' => $picked?->fullName() ?? ($row['query'] ?? ''),
        ]);
    })->values()->all() ?: [$blank];
    $farmerErrors = collect($errors->getMessages())->filter(fn ($m, $key) => str_starts_with($key, 'farmers.'))
        ->mapWithKeys(fn ($messages, $key) => [$key => $messages[0]])
        ->groupBy(fn ($m, $key) => (int) explode('.', $key)[1], true);
@endphp
<x-layouts.app title="NEW REQUEST">
    @if (session('status'))
        <p class="flash rounded-[10px] border-[1.5px] border-ok bg-white px-[16px] py-[10px] text-[14px] font-bold" role="status" data-autohide>{{ session('status') }}</p>
    @endif

    <section class="rounded-[20px] border-[1.5px] border-black/10 bg-white pt-[19.5px] pr-[26.5px] pb-[22px] pl-[21.5px]">
        <h2 class="text-[16px] font-bold leading-[20px]">New Intervention Request</h2>
        <p class="mt-[2px] text-[13px] text-muted">For one farmer or many at once (e.g. an organization). Any farmer may ask, even one not on RSBSA or DA's list. OMAG checks it, names the program and sends it to LGU or DA.</p>
        <div class="divider mt-[10px]"></div>

        <form method="POST" action="{{ route('assistance-requests.store') }}" enctype="multipart/form-data" class="mt-[14px] flex flex-col gap-[12px]"
              x-data="{
                  rows: @js($rows), blank: @js($blank),
                  add() { this.rows.push({ ...this.blank }); },
                  remove(i) { this.rows.splice(i, 1); if (this.rows.length === 0) this.add(); },
                  get hasNew() { return this.rows.some(r => r.mode === 'new'); },
              }">
            @csrf

            <div class="grid grid-cols-2 gap-x-[23px] gap-y-[12px]">
                {{-- Typed as the farmers say it (group, Dec 3); the programs are suggested while typing. --}}
                <div class="col-span-2">
                    <label class="{{ $box }} {{ $border('requested_item') }}">
                        <span class="shrink-0">Intervention asked for:</span>
                        <input type="text" name="requested_item" list="program-suggestions" maxlength="150" required value="{{ old('requested_item') }}"
                               placeholder="Type what they need, e.g. Rice seeds, Fertilizer" class="{{ $control }}" autocomplete="off">
                    </label>
                    <datalist id="program-suggestions">
                        @foreach ($suggestions as $name)
                            <option value="{{ $name }}"></option>
                        @endforeach
                    </datalist>
                    @error('requested_item')<p class="mt-[4px] pl-[4px] text-[12px] font-semibold text-danger">{{ $message }}</p>@enderror
                </div>
                <x-ui.inline-field label="Organization" name="organization" maxlength="150" placeholder="e.g. Samoki Farmers Association (optional)"
                                   :value="old('organization')" :error="$errors->first('organization')" />
                <x-ui.inline-field label="Reason" name="reason" maxlength="500" placeholder="e.g. Seedbeds washed out by the rains"
                                   :value="old('reason')" :error="$errors->first('reason')" />
            </div>

            {{-- The farmers: each gets their own request, so DA's masterlist can approve some and deny others. --}}
            <div class="rounded-[14px] border border-field p-[12px]" data-farmers>
                <div class="flex items-center justify-between">
                    <p class="text-[14px] font-bold">Farmers (<span x-text="rows.length"></span>)</p>
                    <button type="button" @click="add()" class="border-gradient pill-button rounded-[50px] px-[14px] py-[5px] text-[13px] font-bold">+ Add another farmer</button>
                </div>
                @error('farmers')<p class="mt-[4px] text-[12px] font-semibold text-danger">{{ $message }}</p>@enderror
                @foreach ($farmerErrors as $i => $messages)
                    <p class="mt-[4px] text-[12px] font-semibold text-danger">Farmer {{ $i + 1 }}: {{ $messages->first() }}</p>
                @endforeach

                <template x-for="(row, i) in rows" :key="i">
                    <div class="mt-[10px] flex flex-col gap-[8px] rounded-[10px] bg-[#f7f7f9] p-[10px]">
                        <div class="flex items-center gap-[10px] text-[13px] font-bold">
                            <span x-text="'Farmer ' + (i + 1)" class="w-[70px] shrink-0"></span>
                            <label class="flex items-center gap-[4px]"><input type="radio" :name="'mode' + i" value="search" x-model="row.mode"> In AGAPAY</label>
                            <label class="flex items-center gap-[4px]"><input type="radio" :name="'mode' + i" value="new" x-model="row.mode" @change="row.beneficiary_id = ''"> Not in AGAPAY yet</label>
                            <input type="number" step="0.01" min="0" :name="`farmers[${i}][quantity]`" x-model="row.quantity" placeholder="Quantity (optional)" aria-label="Quantity"
                                   class="{{ $small }} ml-auto w-[160px]">
                            <button type="button" @click="remove(i)" class="text-danger hover:underline" :aria-label="'Remove farmer ' + (i + 1)">Remove</button>
                        </div>

                        <div x-show="row.mode === 'search'" class="relative" x-data="{ results: [], open: false,
                                async search() {
                                    row.beneficiary_id = '';
                                    if (row.q.trim().length < 2) { this.results = []; this.open = false; return; }
                                    const res = await fetch(@js(route('beneficiaries.lookup')) + '?q=' + encodeURIComponent(row.q), { headers: { Accept: 'application/json' } });
                                    this.results = res.ok ? await res.json() : []; this.open = true;
                                },
                                pick(r) { row.beneficiary_id = String(r.id); row.q = r.name; this.open = false; },
                            }" @click.outside="open = false">
                            <input type="text" x-model="row.q" @input.debounce.250ms="search()" autocomplete="off" aria-label="Search farmer"
                                   :name="row.mode === 'search' ? `farmers[${i}][query]` : null"
                                   placeholder="Search by name or RSBSA number..." class="{{ $small }} w-full">
                            <input type="hidden" :name="row.mode === 'search' ? `farmers[${i}][beneficiary_id]` : null" :value="row.beneficiary_id">
                            <ul x-cloak x-show="open" class="absolute top-[42px] right-0 left-0 z-30 max-h-[240px] overflow-auto rounded-[10px] border border-field bg-white py-[4px] text-[14px] shadow-[0_8px_24px_color-mix(in_srgb,var(--color-brand)_18%,transparent)]">
                                <template x-for="r in results" :key="r.id">
                                    <li><button type="button" @click="pick(r)" class="hover-tint flex w-full gap-[10px] px-[16px] py-[8px] text-left">
                                        <span class="font-bold" x-text="r.name"></span><span class="text-muted" x-text="r.rsbsa + ' · ' + (r.barangay ?? '')"></span>
                                    </button></li>
                                </template>
                                <li x-show="results.length === 0" class="px-[16px] py-[8px] text-muted">
                                    Not found. <button type="button" class="font-bold text-brand hover:underline" @click="row.mode = 'new'; open = false">Type them in as a new farmer</button>
                                </li>
                            </ul>
                        </div>

                        {{-- Any farmer may ask (group, Dec 3): one not in AGAPAY gets a basic profile, marked as added by request. --}}
                        <template x-if="row.mode === 'new'">
                            <div class="grid grid-cols-[1fr_1fr_1fr_150px_1fr_1fr] gap-[8px]">
                                <input :name="`farmers[${i}][first_name]`" x-model="row.first_name" maxlength="100" required placeholder="First name" aria-label="First name" class="{{ $small }}">
                                <input :name="`farmers[${i}][middle_name]`" x-model="row.middle_name" maxlength="100" placeholder="Middle name" aria-label="Middle name" class="{{ $small }}">
                                <input :name="`farmers[${i}][last_name]`" x-model="row.last_name" maxlength="100" required placeholder="Last name" aria-label="Last name" class="{{ $small }}">
                                <input type="date" :name="`farmers[${i}][birthdate]`" x-model="row.birthdate" required aria-label="Birthdate" class="{{ $small }}">
                                <select :name="`farmers[${i}][barangay_id]`" x-model="row.barangay_id" required aria-label="Barangay" class="{{ $small }} cursor-pointer">
                                    <option value="">Barangay</option>
                                    @foreach ($barangays as $id => $name)
                                        <option value="{{ $id }}">{{ $name }}</option>
                                    @endforeach
                                </select>
                                <input :name="`farmers[${i}][contact_number]`" x-model="row.contact_number" maxlength="20" placeholder="Contact no. (optional)" aria-label="Contact number" class="{{ $small }}">
                            </div>
                        </template>
                    </div>
                </template>
            </div>

            {{-- Proof that the request is needed (group, Dec 3). --}}
            <div>
                <label class="{{ $box }} {{ $border('photos') }}">
                    <span class="shrink-0">Proof Photos:</span>
                    <input type="file" name="photos[]" accept="image/jpeg,image/png" multiple required
                           class="{{ $control }} cursor-pointer file:mr-[10px] file:rounded-[50px] file:border-0 file:bg-tint file:px-[12px] file:py-[4px] file:font-bold">
                </label>
                <p class="mt-[4px] pl-[4px] text-[12px] text-muted">1 to {{ \App\Http\Requests\AssistanceRequestRequest::MAX_PHOTOS }} photos showing why the farmers need it (e.g. the damaged field). They are shown on every request filed here.</p>
                @error('photos')<p class="mt-[4px] pl-[4px] text-[12px] font-semibold text-danger">{{ $message }}</p>@enderror
                @error('photos.*')<p class="mt-[4px] pl-[4px] text-[12px] font-semibold text-danger">{{ $message }}</p>@enderror
            </div>

            <label x-show="hasNew" x-cloak class="flex items-start gap-[8px] text-[13px]">
                <input type="checkbox" name="consent" value="1" :required="hasNew" @checked(old('consent')) class="mt-[3px]">
                <span>The new farmers agreed to have their name, birthdate, barangay and contact number kept in AGAPAY (Data Privacy Act of 2012).</span>
            </label>
            @error('consent')<p class="pl-[4px] text-[12px] font-semibold text-danger">{{ $message }}</p>@enderror

            <button type="submit" class="bg-brand-bar gradient-button mt-[10px] h-[47px] w-full rounded-[50px] text-[20px] font-bold leading-[24px] text-white"
                    x-text="rows.length > 1 ? 'File ' + rows.length + ' Requests' : 'File Request'">File Request</button>
        </form>
    </section>

    <x-ui.card title="Your recent requests">
        <div class="mt-[12px] grid grid-cols-[1fr_1fr_160px_160px] pl-[4px] text-[13px] font-medium text-muted" aria-hidden="true">
            <span>Farmer</span><span>Asked for</span><span>Filed</span><span class="text-center">Status</span>
        </div>
        <div class="divider mt-[8px]"></div>
        @forelse ($recent as $filed)
            <div class="grid h-[45px] grid-cols-[1fr_1fr_160px_160px] items-center pl-[4px] text-[14px] font-bold">
                <span class="truncate pr-[12px]">{{ $filed->beneficiary->fullName() }}</span>
                <span class="truncate pr-[12px]">{{ $filed->itemName() }}</span>
                <span>{{ $filed->created_at->format('M j, Y') }}</span>
                <x-ui.status-chip :tone="$filed->statusTone()" :pulse="$filed->isPending()">{{ $filed->statusLabel() }}</x-ui.status-chip>
            </div>
        @empty
            <p class="py-[14px] pl-[4px] text-[13px] font-bold">You have not filed any requests yet.</p>
        @endforelse
    </x-ui.card>
</x-layouts.app>
