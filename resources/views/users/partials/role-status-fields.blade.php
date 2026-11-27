@php($roles = \App\Models\Role::orderBy('id')->get())
@php($error = ($failed ?? true) ? $errors->getBag($bag)->first('role_id') : null)
@php($barangayError = ($failed ?? true) ? $errors->getBag($bag)->first('barangay_id') : null)
@php($barangaySlugRoleId = $roles->firstWhere('slug', \App\Models\Role::BARANGAY)?->id)
{{-- A barangay secretary's account belongs to one barangay: the Barangay field shows when that role is picked. --}}
<div x-data="{ role: @js((string) $roleId) }" class="contents">
<div>
    <label class="flex h-[44px] items-center rounded-[10px] border bg-white px-[16px] text-[14px] font-bold {{ $error ? 'border-bad' : 'border-field' }}">
        <span class="shrink-0">Role:</span>
        <select name="role_id" x-model="role" class="ml-[6px] h-full flex-1 cursor-pointer bg-transparent font-bold outline-none">
            <option value="">No Role</option>
            @foreach ($roles as $role)
                <option value="{{ $role->id }}" title="{{ $role->name }}" @selected((string) $roleId === (string) $role->id)>{{ $role->short_name }}</option>
            @endforeach
        </select>
    </label>
    @if ($error)
        <p class="mt-[4px] pl-[4px] text-[12px] font-semibold text-danger">{{ $error }}</p>
    @endif
</div>
<label class="flex h-[44px] items-center rounded-[10px] border border-field bg-white px-[16px] text-[14px] font-bold">
    <span class="shrink-0">Status:</span>
    <select name="status" class="ml-[6px] h-full flex-1 cursor-pointer bg-transparent font-bold outline-none">
        <option value="active" @selected($status === 'active')>Active</option>
        <option value="inactive" @selected($status === 'inactive')>Inactive</option>
    </select>
</label>
<div class="col-span-2" x-show="role === @js((string) $barangaySlugRoleId)" x-cloak>
    <label class="flex h-[44px] items-center rounded-[10px] border bg-white px-[16px] text-[14px] font-bold {{ $barangayError ? 'border-bad' : 'border-field' }}">
        <span class="shrink-0">Barangay:</span>
        <select name="barangay_id" class="ml-[6px] h-full flex-1 cursor-pointer bg-transparent font-bold outline-none">
            <option value="">Choose the barangay</option>
            @foreach (\App\Models\Barangay::options() as $id => $name)
                <option value="{{ $id }}" @selected((string) ($barangayId ?? '') === (string) $id)>{{ $name }}</option>
            @endforeach
        </select>
    </label>
    @if ($barangayError)
        <p class="mt-[4px] pl-[4px] text-[12px] font-semibold text-danger">{{ $barangayError }}</p>
    @endif
</div>
</div>
