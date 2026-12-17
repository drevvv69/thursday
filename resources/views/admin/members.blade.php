@extends('layouts.admin')
@section('title','Accounts')
@section('heading','Accounts')
@section('lead','Create and manage Citizen, Staff, SB Member, and Administrator accounts.')

@section('heading-actions')
  <button type="button" class="btn primary" data-open="addAccount">+ Add Account</button>
@endsection

@push('head')
<style>
  .import-mode-switch{display:flex;gap:8px;flex-wrap:wrap;padding:4px 0}
  .import-mode-button{border:1px solid #cbd5e1;background:#fff;color:#334155}
  .import-mode-button.is-active{border-color:#112e5b;background:#112e5b;color:#fff}
  .import-format-table{width:100%;margin:4px 0 8px;border-collapse:collapse;font-size:12px}
  .import-format-table th,.import-format-table td{padding:8px 10px;border-bottom:1px solid #e2e8f0;text-align:left;vertical-align:top}
  .import-format-table th{background:#f8fafc;color:#475569}
  .import-format-table code{white-space:nowrap}
  .import-office-list{margin-top:5px}
  .import-office-list summary{color:#0f294a;font-weight:700;cursor:pointer}
  .import-office-list ul{max-height:150px;margin:7px 0 0;padding:8px 10px 8px 28px;overflow-y:auto;border:1px solid #e2e8f0;border-radius:7px;background:#fff}
  .import-office-list li{margin:2px 0}
  [data-import-panel]{min-width:0}
  .import-summary{margin-bottom:16px;padding:16px 18px;border-radius:10px}
  .import-summary h2{margin:0 0 12px;font-size:15px;font-weight:800}
  .import-summary-counts{display:flex;flex-wrap:wrap;gap:10px;margin:0}
  .import-summary-counts>div{display:flex;min-width:120px;align-items:center;justify-content:space-between;gap:10px;padding:8px 10px;border-radius:8px;background:rgba(255,255,255,.72)}
  .import-summary-counts dt{font-size:12px;font-weight:700}
  .import-summary-counts dd{margin:0;font-size:16px;font-weight:800}
  .import-summary-errors{max-height:160px;margin:12px 0 0;padding:10px 10px 10px 28px;overflow-y:auto;border-radius:8px;background:rgba(255,255,255,.72);font-size:12px}
  .import-summary-error{border:1px solid #fecaca;background:#fef2f2;color:#991b1b}
  .import-summary-warning{border:1px solid #fde68a;background:#fffbeb;color:#92400e}
  .import-summary-success{border:1px solid #a7f3d0;background:#ecfdf5;color:#065f46}
  .import-summary-neutral{border:1px solid #cbd5e1;background:#f8fafc;color:#334155}
</style>
@endpush

@section('content')
@if($errors->has('account_import'))
<div class="flash err" role="alert">{{ $errors->first('account_import') }}</div>
@endif
@if($errors->has('members'))
<div class="flash err" role="alert">{{ $errors->first('members') }}</div>
@endif
@if($errors->has('personnel_import_file'))
<div class="flash err" role="alert">{{ $errors->first('personnel_import_file') }}</div>
@endif
@if($errors->has('resident_registry_file'))
<div class="flash err" role="alert">{{ $errors->first('resident_registry_file') }}</div>
@endif
@if(session('import_summary'))
  @php
    $importSummary = session('import_summary');
    $failedCount = count($importSummary['failed'] ?? []);
    $insertedCount = (int) ($importSummary['inserted'] ?? 0);
    $skippedCount = (int) ($importSummary['skipped'] ?? 0);
    $emailFailureCount = (int) ($importSummary['email_failures'] ?? 0);
    $hasFailures = $failedCount > 0 || $emailFailureCount > 0;
    $summaryClass = $insertedCount === 0 && $hasFailures
      ? 'import-summary-error'
      : ($insertedCount > 0 && $hasFailures
        ? 'import-summary-warning'
        : ($failedCount === 0 && ($insertedCount > 0 || $skippedCount > 0)
          ? 'import-summary-success'
          : 'import-summary-neutral'));
  @endphp
  <section class="import-summary {{ $summaryClass }}" role="{{ $hasFailures ? 'alert' : 'status' }}" aria-labelledby="import-summary-title">
    <h2 id="import-summary-title">{{ $importSummary['type'] }} Import Summary</h2>
    <dl class="import-summary-counts">
      <div><dt>Inserted</dt><dd>{{ $insertedCount }}</dd></div>
      <div><dt>Skipped Duplicates</dt><dd>{{ $skippedCount }}</dd></div>
      <div><dt>Failed Rows</dt><dd>{{ $failedCount }}</dd></div>
      @if($emailFailureCount > 0)
        <div><dt>Temporary Password Email Failures</dt><dd>{{ $emailFailureCount }}</dd></div>
      @endif
    </dl>
    @if($emailFailureCount > 0)
      <p role="alert">Temporary password emails could not be delivered for {{ $emailFailureCount }} account(s). Check the application logs and resend those credentials.</p>
    @endif
    @if($failedCount > 0)
      <ul class="import-summary-errors">
        @foreach($importSummary['failed'] as $failure)<li>{{ $failure }}</li>@endforeach
      </ul>
    @endif
  </section>
@endif
@if(session('status') && ! session('import_summary'))
<div class="flash" role="status">{{ session('status') }}</div>
@endif
<x-admin.table-card
  title="All accounts"
  subtitle="Manage Citizen, Staff, SB Member, and Administrator accounts."
>
  <x-slot:actions>
    <x-data-toolbar
      :count="$members->total().' accounts'"
      import-dialog="importAccounts"
      :import-options="[
        ['label' => 'Import Resident RBI (Masterlist)', 'dialog' => 'importAccounts', 'mode' => 'rbi'],
        ['label' => 'Import Staff & SB Member Accounts', 'dialog' => 'importAccounts', 'mode' => 'personnel'],
      ]"
      :csv-url="route('admin.members.export.csv', request()->query())"
    />
  </x-slot:actions>
  <x-slot:filters>
    <form class="admin-filter-bar account-filters" method="GET" action="{{ route('admin.members.index') }}">
      <label class="admin-filter-field admin-filter-search" for="account-search">Search accounts
        <input id="account-search" type="search" name="q" value="{{ $filters['q'] }}" placeholder="Name, username, email or ID number">
      </label>
      <label class="admin-filter-field" for="account-role">Role
        <select class="form-select" id="account-role" name="role">
          <option value="">All roles</option>
          <option value="citizen" @selected($filters['role']==='citizen')>Citizen</option>
          <option value="staff" @selected($filters['role']==='staff')>Staff</option>
          <option value="sb_member" @selected($filters['role']==='sb_member')>SB Member</option>
          <option value="admin" @selected($filters['role']==='admin')>Administrator</option>
        </select>
      </label>
      <label class="admin-filter-field" for="account-status">Status
        <select class="form-select" id="account-status" name="status">
          <option value="">All statuses</option>
          <option value="active" @selected($filters['status']==='active')>Active</option>
          <option value="pending" @selected($filters['status']==='pending')>Pending Activation</option>
          <option value="inactive" @selected($filters['status']==='inactive')>Inactive</option>
          <option value="suspended" @selected($filters['status']==='suspended')>Suspended</option>
        </select>
      </label>
      <div class="admin-filter-actions">
        <button type="submit" class="btn primary">Filter</button>
        <a class="btn admin-filter-reset" href="{{ route('admin.members.index') }}">Reset</a>
      </div>
    </form>
  </x-slot:filters>
  <div class="table-wrap">
  <table class="table responsive-table" data-sortable>
    <caption>All system accounts</caption>
    <thead><tr><th scope="col" data-sort-type="text">Account</th><th scope="col" data-sort-type="text">Username</th><th scope="col" data-sort-type="text">Role</th><th scope="col" data-sort-type="text">Status</th><th scope="col">ACTIONS</th></tr></thead>
    <tbody>
    @forelse($members as $member)
      <tr>
        @php
          $accountStatus = match ($member->status) {
            'active' => ['Active', 'green'],
            'pending' => [
              $member->role === 'citizen'
                ? ($member->is_victoria_masterlist ? 'Pending Email Activation' : 'Pending Residency Review')
                : ($member->must_change_password ? 'Pending Password Change' : 'Pending Review'),
              'warning',
            ],
            'suspended' => ['Suspended', 'red'],
            default => ['Inactive', 'grey'],
          };
        @endphp
        <td data-label="Account">
          <div class="value-sm">{{ $member->name }}</div><div class="muted small">{{ $member->email ?: $member->mobile }}</div>
          @if($member->status === 'pending' && $member->residency_proof_path)
            <a class="muted small" href="{{ route('admin.members.residency-proof', $member) }}" target="_blank" rel="noopener">View residency proof</a>
          @endif
        </td>
        <td data-label="Username">
          <div>{{ $member->username }}</div>
          @if($member->role === 'citizen')
            <div class="muted small whitespace-nowrap">{{ $member->is_victoria_masterlist ? 'RBI Verified' : 'Manual Registration' }}</div>
          @endif
        </td>
        <td data-label="Role">
          <div class="account-role-cell">
            <span class="tag">{{ $member->roleLabel() }}</span>
            @if($member->role === 'citizen')
              <span class="muted small account-role-meta">{{ $member->is_victoria_masterlist ? 'Victoria masterlist' : 'Not on Victoria masterlist' }}</span>
            @endif
          </div>
        </td>
        <td data-label="Status"><span class="pill {{ $accountStatus[1] }}">{{ $accountStatus[0] }}</span></td>
        <td data-label="Actions">
          <details class="row-actions">
            <summary class="btn small-btn" aria-label="Manage account {{ $member->name }}">Manage</summary>
            <div class="row-actions-menu">
              <button type="button" class="btn small-btn" data-open="edit-{{ $member->id }}">Edit account</button>
              @if(!($member->isAdmin() && $member->id===auth()->id()) && $member->status === 'inactive')
                <button type="button" class="btn small-btn danger" data-open="hard-{{ $member->id }}">Delete</button>
              @endif
              <button type="button" class="btn small-btn" data-open="change-password-{{ $member->id }}">Change password</button>
            </div>
          </details>
        </td>
      </tr>
    @empty<tr><td colspan="5" class="empty">No accounts match the filters.</td></tr>@endforelse
    </tbody>
  </table>
  </div>
  <x-slot:footer>
    <span>
      @if($members->hasPages())
        Showing {{ $members->firstItem() }}–{{ $members->lastItem() }} of {{ $members->total() }} accounts
      @else
        Showing all {{ $members->total() }} {{ \Illuminate\Support\Str::plural('account', $members->total()) }}
      @endif
    </span>
    @if($members->hasPages())
      <span class="pager">
        @if($members->onFirstPage())<span>Previous</span>@else<a href="{{ $members->previousPageUrl() }}">Previous</a>@endif
        @if($members->hasMorePages())<a href="{{ $members->nextPageUrl() }}">Next</a>@else<span>Next</span>@endif
      </span>
    @endif
  </x-slot:footer>
</x-admin.table-card>
<section class="card"><h2>Activity summary</h2><p class="muted small">Latest 10 account actions.</p>
@forelse($activity as $log)<div class="top-rule act"><b>{{ $log->event }}</b><div class="muted small">{{ $log->actor_name }} · {{ $log->detail }}</div><div class="muted small">{{ $log->created_at->format('d M Y, h:i A') }}</div></div>@empty<p class="muted">No activity recorded yet.</p>@endforelse
</section>

@foreach($members as $member)
@php
  $isEditingMember = request()->query('edit_member') == $member->id;
  $editRole = $isEditingMember ? old('role', $member->role) : $member->role;
  $editOffice = $isEditingMember ? old('office_or_committee', $member->office_or_committee) : $member->office_or_committee;
  if (! filled($editOffice)) {
    $editOffice = match ($editRole) {
      'staff' => 'MENRO (Environment & Sanitation)',
      'sb_member' => 'SB Committee on Environment',
      default => null,
    };
  }
@endphp
<dialog id="edit-{{ $member->id }}" class="dialog account-edit-dialog" aria-labelledby="edit-title-{{ $member->id }}">
  <div class="account-edit-header">
    <div class="account-edit-title-group">
      <x-back-link close-dialog label="Back to accounts" class="dialog-back-link" />
      <h2 id="edit-title-{{ $member->id }}">Edit Account <span>· {{ $member->roleLabel() }}</span></h2>
    </div>
    <button type="button" class="account-edit-close" aria-label="Close edit account dialog" onclick="this.closest('dialog').close()">×</button>
  </div>
  <div class="account-edit-body">
    <form id="edit-form-{{ $member->id }}" method="POST" action="{{ route('admin.members.update',$member) }}" class="account-edit-form">@csrf @method('PUT')
      <div class="field"><label for="en-{{ $member->id }}">Full name *</label><input id="en-{{ $member->id }}" name="name" value="{{ $isEditingMember ? old('name', $member->name) : $member->name }}" required>@if($isEditingMember)@error('name', 'editMember')<div class="error" role="alert">{{ $message }}</div>@enderror @endif</div>
      <div class="field"><label for="eu-{{ $member->id }}">Username *</label><input id="eu-{{ $member->id }}" name="username" value="{{ $isEditingMember ? old('username', $member->username) : $member->username }}" required>@if($isEditingMember)@error('username', 'editMember')<div class="error" role="alert">{{ $message }}</div>@enderror @endif</div>
      <div class="field">
        <label for="ee-{{ $member->id }}">Email address *</label>
        <input id="ee-{{ $member->id }}" type="email" name="email" value="{{ $isEditingMember ? old('email', $member->email) : $member->email }}" required aria-describedby="email-help-{{ $member->id }}">
        <small id="email-help-{{ $member->id }}" class="account-edit-help">{{ $member->isAdmin() ? 'Used for account notifications and recovery.' : 'Used for account verification and notifications.' }}</small>
        @if($isEditingMember)@error('email', 'editMember')<div class="error" role="alert">{{ $message }}</div>@enderror @endif
      </div>
      <div class="field"><label for="id-number-{{ $member->id }}">ID number</label><input id="id-number-{{ $member->id }}" name="id_number" value="{{ $isEditingMember ? old('id_number', $member->id_number) : $member->id_number }}" maxlength="60">@if($isEditingMember)@error('id_number', 'editMember')<div class="error" role="alert">{{ $message }}</div>@enderror @endif</div>
      <div class="field"><label for="birthdate-{{ $member->id }}">Birthdate</label><input id="birthdate-{{ $member->id }}" type="date" name="birthdate" value="{{ $isEditingMember ? old('birthdate', $member->birthdate?->format('Y-m-d')) : $member->birthdate?->format('Y-m-d') }}" max="{{ now()->subDay()->format('Y-m-d') }}">@if($isEditingMember)@error('birthdate', 'editMember')<div class="error" role="alert">{{ $message }}</div>@enderror @endif</div>
      @if(! $member->isAdmin() || $member->id !== auth()->id())
      <div class="field">
        <label for="role-{{ $member->id }}">System Role *</label>
        <select class="form-select" id="role-{{ $member->id }}" name="role" required data-member-role-select="{{ $member->id }}" data-original-value="{{ $member->role }}" data-confirm-role-change="Changing this system role changes account permissions. Continue?">
          <option value="citizen" @selected(($isEditingMember ? old('role', $member->role) : $member->role) === 'citizen')>Citizen</option>
          <option value="staff" @selected(($isEditingMember ? old('role', $member->role) : $member->role) === 'staff')>Municipal Staff</option>
          <option value="sb_member" @selected(($isEditingMember ? old('role', $member->role) : $member->role) === 'sb_member')>SB Member</option>
          <option value="admin" @selected(($isEditingMember ? old('role', $member->role) : $member->role) === 'admin')>Administrator</option>
        </select>
        @if($isEditingMember)@error('role', 'editMember')<div class="error" role="alert">{{ $message }}</div>@enderror @endif
      </div>
      <div class="field" id="office-field-{{ $member->id }}" @if(! in_array($editRole, ['staff', 'sb_member'], true)) hidden @endif>
        <label for="office-{{ $member->id }}">Office / committee (for Staff or SB Member)</label>
        <input class="form-control" id="office-{{ $member->id }}" name="office_or_committee" list="office-options-{{ $member->id }}" value="{{ $editOffice }}" maxlength="100" placeholder="Choose a preset or enter a custom office">
        <datalist id="office-options-{{ $member->id }}">
          @if($editRole === 'staff')
            <option value="MENRO (Environment &amp; Sanitation)"></option>
          @elseif($editRole === 'sb_member')
            <option value="SB Committee on Environment"></option>
          @endif
        </datalist>
        <small class="account-edit-help">Choose a preset or type a custom office/committee. Saved for Staff and SB Member accounts.</small>
        @if($isEditingMember)@error('office_or_committee', 'editMember')<div class="error" role="alert">{{ $message }}</div>@enderror @endif
      </div>
      @endif
      @unless($member->isAdmin())
        <div class="field">
          <label for="barangay-{{ $member->id }}">Registered Barangay @if($member->role === 'citizen')*@else(optional)@endif</label>
          <select class="form-select" id="barangay-{{ $member->id }}" name="barangay" @required($member->role === 'citizen')>
            <option value="">Choose barangay...</option>
            @foreach($barangays as $barangay)
              <option value="{{ $barangay->name }}" @selected(($isEditingMember ? old('barangay', $member->barangay?->name) : $member->barangay?->name) === $barangay->name)>{{ $barangay->name }}{{ $barangay->is_active ? '' : ' (inactive)' }}</option>
            @endforeach
          </select>
          @if($isEditingMember)@error('barangay', 'editMember')<div class="error" role="alert">{{ $message }}</div>@enderror @endif
        </div>
      @endunless
      <div class="field"><label for="em-{{ $member->id }}">Mobile</label><input id="em-{{ $member->id }}" name="mobile" value="{{ $isEditingMember ? old('mobile', $member->mobile) : $member->mobile }}">@if($isEditingMember)@error('mobile', 'editMember')<div class="error" role="alert">{{ $message }}</div>@enderror @endif</div>
      @if($member->isSbMember())
        <section class="account-edit-role-section" aria-labelledby="committee-heading-{{ $member->id }}">
          <h3 id="committee-heading-{{ $member->id }}">Committee assignments</h3>
          <p class="account-edit-help">Select any number. Each committee can be assigned to only one SB Member.</p>
          @php
            $assignedCommitteeKeys = $member->committeeAssignments->pluck('key')->all();
            $selectedCommitteeKeys = $isEditingMember ? old('committees', $assignedCommitteeKeys) : $assignedCommitteeKeys;
            $selectedCommitteeKeys = is_array($selectedCommitteeKeys) ? array_map('strval', $selectedCommitteeKeys) : [];
          @endphp
          <div class="committee-assignment-list account-edit-committee-list">
            @foreach($committees as $committee)
              @php
                $assignedToOther = $committee->assigned_user_id && (int) $committee->assigned_user_id !== (int) $member->id;
              @endphp
              <label class="committee-assignment-option{{ $assignedToOther ? ' is-assigned' : '' }}">
                <input type="checkbox" name="committees[]" value="{{ $committee->key }}" @checked(in_array($committee->key, $selectedCommitteeKeys, true)) @disabled($assignedToOther)>
                <span>
                  {{ $committee->name }}
                  @if($assignedToOther)
                    <small>Assigned to {{ $committee->assigned_user_name ?: 'another SB Member' }}</small>
                  @endif
                </span>
              </label>
            @endforeach
          </div>
          @if($isEditingMember)
            @foreach($errors->getBag('editMember')->getMessages() as $errorKey => $messages)
              @if($errorKey === 'committees' || str_starts_with($errorKey, 'committees.'))
                <div class="error" role="alert">{{ $messages[0] }}</div>
                @break
              @endif
            @endforeach
          @endif
        </section>
      @endif
    </form>
    @if($member->isSbMember())
      <details class="committee-create-inline" @if($errors->getBag('createCommittee')->any() && old('return_member_id') == $member->id) open @endif>
        <summary>Add a new committee</summary>
        <form method="POST" action="{{ route('admin.committees.store') }}" class="stack">
          @csrf
          <input type="hidden" name="return_member_id" value="{{ $member->id }}">
          <div class="field">
            <label for="committee-name-{{ $member->id }}">Committee name *</label>
            <input id="committee-name-{{ $member->id }}" name="committee_name" value="{{ old('return_member_id') == $member->id ? old('committee_name') : '' }}" maxlength="190" required>
            @if(old('return_member_id') == $member->id)
              @error('committee_name', 'createCommittee')<div class="error" role="alert">{{ $message }}</div>@enderror
            @endif
          </div>
          <button type="submit" class="btn">Add and assign committee</button>
        </form>
      </details>
    @endif
  </div>
  <div class="account-edit-footer">
    @if($member->status === 'suspended')
      <span class="muted small">Suspension is lifted by dismissing a violation.</span>
    @elseif($member->status === 'pending' && $member->must_change_password)
      <span class="muted small">{{ $member->role === 'citizen' ? 'Awaiting email activation code verification.' : 'Awaiting first sign-in and permanent password setup.' }}</span>
    @elseif($member->status === 'pending' && $member->role === 'citizen' && ! $member->is_victoria_masterlist)
      <form method="POST" action="{{ route('admin.members.reject-registration', $member) }}" data-confirm="Reject this registration and permanently delete the uploaded residency proof?">@csrf<button type="submit" class="btn small-btn danger">Reject registration</button></form>
      <form method="POST" action="{{ route('admin.members.toggle',$member) }}" class="edit-toggle-form" data-confirm="Approve this registration and allow the citizen to sign in?">@csrf<button type="submit" class="btn small-btn primary">Approve registration</button></form>
    @elseif(!($member->isAdmin() && $member->id===auth()->id()))
      <form method="POST" action="{{ route('admin.members.toggle',$member) }}" class="edit-toggle-form" data-confirm="{{ $member->status === 'pending' ? 'Approve this registration and allow the citizen to sign in?' : ($member->status === 'inactive' ? 'Reactivate this account?' : 'Deactivate this account? The user will lose access until reactivated.') }}">@csrf<button type="submit" class="btn small-btn danger">{{ $member->status === 'pending' ? 'Approve registration' : ($member->status === 'inactive' ? 'Reactivate' : 'Deactivate') }}</button></form>
    @endif
    <div class="account-edit-footer-actions">
      <button type="submit" form="edit-form-{{ $member->id }}" class="btn primary">Save changes</button>
    </div>
  </div>
</dialog>
<dialog id="change-password-{{ $member->id }}" class="dialog">
  <form method="POST" action="{{ route('admin.members.change-password',$member) }}" class="stack">@csrf
    <h2>Change password for {{ $member->username }}</h2>
    <p class="muted">The new password takes effect immediately.</p>
    <input type="hidden" name="change_password_member_id" value="{{ $member->id }}">
    <div class="field">
      <label for="member-password-{{ $member->id }}">New password</label>
      <input id="member-password-{{ $member->id }}" type="password" name="password" minlength="8" autocomplete="new-password" required placeholder="{{ \App\Support\PasswordPolicy::PLACEHOLDER }}" pattern="{{ \App\Support\PasswordPolicy::PATTERN }}" title="{{ \App\Support\PasswordPolicy::TITLE }}">
      @error('password', 'changePassword')<div class="error">{{ $message }}</div>@enderror
    </div>
    <div class="field">
      <label for="member-password-confirmation-{{ $member->id }}">Confirm new password</label>
      <input id="member-password-confirmation-{{ $member->id }}" type="password" name="password_confirmation" minlength="8" autocomplete="new-password" required placeholder="Re-enter the new password">
    </div>
    @error('change_password_member_id', 'changePassword')<div class="error">{{ $message }}</div>@enderror
    <p class="hint">Use at least 8 characters, including letters, numbers and a special character (e.g. @ # $ !).</p>
    <div class="actions"><button type="button" class="btn" onclick="this.closest('dialog').close()">Cancel</button><button type="submit" class="btn primary">Change password</button></div>
  </form>
</dialog>
@if($member->status === 'inactive')
<dialog id="hard-{{ $member->id }}" class="dialog">
  <form method="POST" action="{{ route('admin.members.destroy',$member) }}" class="stack">@csrf @method('DELETE')
    <h2>Permanently delete account</h2><p class="muted">Type <b>{{ $member->username }}</b> to confirm. Inactive accounts only.</p>
    <input type="text" name="username_confirm" required placeholder="{{ $member->username }}">
    <div class="actions"><button type="button" class="btn" onclick="this.closest('dialog').close()">Cancel</button><button type="submit" class="btn danger solid">Delete permanently</button></div>
  </form>
</dialog>
@endif
@endforeach

<dialog id="addAccount" class="dialog account-editor-dialog">
  @php
    $addAccountRole = old('role', 'citizen');
    $addAccountOffice = old('office_or_committee');
    if (! filled($addAccountOffice)) {
      $addAccountOffice = match ($addAccountRole) {
        'staff' => 'MENRO (Environment & Sanitation)',
        'sb_member' => 'SB Committee on Environment',
        default => null,
      };
    }
  @endphp
  <form method="POST" action="{{ route('admin.members.store') }}" class="stack account-editor-form">@csrf
    <h2>+ Add Account</h2>
    <p class="muted small">Staff, SB Member, and Admin accounts receive a random temporary password by email and must set a permanent password on first sign-in. Citizen accounts continue through email verification.</p>
    <div class="field">
      <label for="new-account-role">Role *</label>
      <select class="form-select" id="new-account-role" name="role" required>
        <option value="citizen" @selected(old('role', 'citizen') === 'citizen')>Citizen</option>
        <option value="staff" @selected(old('role') === 'staff')>Municipal Staff</option>
        <option value="sb_member" @selected(old('role') === 'sb_member')>SB Member</option>
      </select>
      @error('role')<div class="error">{{ $message }}</div>@enderror
    </div>
    <div class="field">
      <label for="new-account-id">ID number *</label>
      <input id="new-account-id" name="id_number" value="{{ old('id_number') }}" maxlength="60" required>
      @error('id_number')<div class="error">{{ $message }}</div>@enderror
    </div>
    <div class="field">
      <label for="new-account-name">Full name *</label>
      <input id="new-account-name" name="full_name" value="{{ old('full_name') }}" maxlength="120" required>
      @error('full_name')<div class="error">{{ $message }}</div>@enderror
    </div>
    <div class="field">
      <label for="new-account-email">Email *</label>
      <input id="new-account-email" type="email" name="email" value="{{ old('email') }}" maxlength="190" required>
      @error('email')<div class="error">{{ $message }}</div>@enderror
    </div>
    <div class="field">
      <label for="new-account-birthdate">Birthdate *</label>
      <input id="new-account-birthdate" type="date" name="birthdate" value="{{ old('birthdate') }}" max="{{ now()->subDay()->format('Y-m-d') }}" required>
      @error('birthdate')<div class="error">{{ $message }}</div>@enderror
    </div>
    <div class="field">
      <label for="new-account-barangay">Registered Barangay <span data-account-barangay-label>*</span></label>
      <select class="form-select" id="new-account-barangay" name="barangay" data-account-barangay>
        <option value="">Choose barangay...</option>
        @foreach($barangays->where('is_active', true) as $barangay)
          <option value="{{ $barangay->name }}" @selected(old('barangay') === $barangay->name)>{{ $barangay->name }}</option>
        @endforeach
      </select>
      @error('barangay')<div class="error">{{ $message }}</div>@enderror
    </div>
    <div class="field" id="new-account-office-field" @if(! in_array($addAccountRole, ['staff', 'sb_member'], true)) hidden @endif>
      <label for="new-account-office">Office / Committee</label>
      <input class="form-control" id="new-account-office" name="office_or_committee" list="new-account-office-options" value="{{ $addAccountOffice }}" maxlength="100" placeholder="Choose a preset or enter a custom office">
      <datalist id="new-account-office-options">
        @if($addAccountRole === 'staff')
          <option value="MENRO (Environment &amp; Sanitation)"></option>
        @elseif($addAccountRole === 'sb_member')
          <option value="SB Committee on Environment"></option>
        @endif
      </datalist>
      @error('office_or_committee')<div class="error">{{ $message }}</div>@enderror
    </div>
    <div class="actions">
      <button type="button" class="btn" onclick="this.closest('dialog').close()">Cancel</button>
      <button type="submit" class="btn primary">Add Account</button>
    </div>
  </form>
</dialog>

<dialog id="importAccounts" class="dialog dialog-wide">
  <div class="stack">
    <h2>Bulk account and resident import</h2>
    <div class="import-mode-switch" role="tablist" aria-label="Import mode">
      <button type="button" class="btn import-mode-button is-active" role="tab" aria-selected="true" data-import-mode="rbi">Barangay Resident Masterlist (RBI)</button>
      <button type="button" class="btn import-mode-button" role="tab" aria-selected="false" data-import-mode="personnel">Staff &amp; SB Member Accounts</button>
    </div>

    <section data-import-panel="rbi" class="stack">
      <form method="POST" action="{{ route('admin.members.resident-registry.import') }}" enctype="multipart/form-data" class="stack">@csrf
        <p class="muted small">Imports unclaimed RBI reference records only. It does not create accounts or passwords.</p>
        <p><a class="btn outline" href="{{ route('admin.members.resident-registry.template') }}">Download RBI CSV Template</a></p>
        <div class="field">
          <label for="resident-registry-file">CSV or Excel file *</label>
          <input id="resident-registry-file" type="file" name="resident_registry_file" accept=".csv,.xlsx,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required>
          @error('resident_registry_file')<div class="error">{{ $message }}</div>@enderror
        </div>
        <table class="table import-format-table">
          <thead><tr><th>Column</th><th>Requirement</th><th>Format / Example</th></tr></thead>
          <tbody>
            <tr><td><code>first_name</code></td><td>Required</td><td>2–60 letters/spaces/hyphens; Title Case; <code>Juan</code></td></tr>
            <tr><td><code>middle_name</code></td><td>Optional</td><td>Full middle name or blank; <code>Santos</code></td></tr>
            <tr><td><code>last_name</code></td><td>Required</td><td>2–60 letters/spaces/hyphens/suffixes; <code>Dela Cruz</code></td></tr>
            <tr><td><code>birthdate</code></td><td>Required</td><td><code>YYYY-MM-DD</code>; at least 15 years old; <code>1998-04-12</code></td></tr>
            <tr><td><code>barangay</code></td><td>Required</td><td>Official Victoria, Oriental Mindoro barangay; <code>Poblacion I</code></td></tr>
          </tbody>
        </table>
        <div class="actions">
          <button type="button" class="btn" onclick="this.closest('dialog').close()">Cancel</button>
          <button type="submit" class="btn primary">Import resident masterlist</button>
        </div>
      </form>
    </section>

    <section data-import-panel="personnel" class="stack" hidden>
      <form method="POST" action="{{ route('admin.members.import') }}" enctype="multipart/form-data" class="stack">@csrf
        <p class="muted small">Creates Municipal Staff and SB Member accounts directly from the uploaded list. Temporary passwords are randomly generated and credentials are emailed securely.</p>
        <p><a class="btn outline" href="{{ route('admin.members.import-template') }}">Download Staff &amp; SB CSV Template</a></p>
        <div class="field">
          <label for="personnel-import-file">CSV or Excel file *</label>
          <input id="personnel-import-file" type="file" name="personnel_import_file" accept=".csv,.xlsx,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required>
          @error('personnel_import_file')<div class="error">{{ $message }}</div>@enderror
        </div>
        <table class="table import-format-table">
          <thead><tr><th>Column</th><th>Requirement</th><th>Format / Example</th></tr></thead>
          <tbody>
            <tr><td><code>employee_id</code></td><td>Required / Unique</td><td><code>EMP-2026-001</code>; stored as the employee ID and account ID</td></tr>
            <tr><td><code>first_name</code></td><td>Required</td><td>2–60 letters/spaces/hyphens; <code>Juan</code></td></tr>
            <tr><td><code>middle_name</code></td><td>Optional</td><td>Full middle name or blank; <code>Santos</code></td></tr>
            <tr><td><code>last_name</code></td><td>Required</td><td>2–60 letters/spaces/hyphens/suffixes; <code>Dela Cruz Jr.</code></td></tr>
            <tr><td><code>email</code></td><td>Required / Unique</td><td>Lowercase official email; <code>j.delacruz@victoria-ormindoro.gov.ph</code></td></tr>
            <tr><td><code>role</code></td><td>Required</td><td>Accepted values: <code>staff</code> or <code>sb_member</code> (case-insensitive)</td></tr>
            <tr>
              <td><code>office_or_committee</code></td>
              <td>Optional</td>
              <td>
                Leave blank to use the role default (<code>MENRO (Environment &amp; Sanitation)</code> for <code>staff</code>, <code>SB Committee on Environment</code> for <code>sb_member</code>); otherwise enter an accepted Municipal Office for <code>staff</code> or SB Standing Committee for <code>sb_member</code> (case-insensitive):
                <details class="import-office-list">
                  <summary>View accepted office / committee names</summary>
                  <ul>
                    @foreach(config('admin.personnel_offices', []) as $office)
                      <li>{{ $office }}</li>
                    @endforeach
                  </ul>
                </details>
              </td>
            </tr>
          </tbody>
        </table>
        <div class="actions">
          <button type="button" class="btn" onclick="this.closest('dialog').close()">Cancel</button>
          <button type="submit" class="btn primary">Import Staff &amp; SB Accounts</button>
        </div>
      </form>
    </section>
  </div>
</dialog>
@push('scripts')
<script>
const activateImportMode=(mode)=>{
  document.querySelectorAll('[data-import-mode]').forEach(item=>{
    const active=item.dataset.importMode===mode;
    item.classList.toggle('is-active',active);
    item.setAttribute('aria-selected',active?'true':'false');
  });
  document.querySelectorAll('[data-import-panel]').forEach(panel=>{
    panel.hidden=panel.dataset.importPanel!==mode;
  });
};
document.querySelectorAll('[data-import-mode]').forEach(button=>{
  button.addEventListener('click',()=>{
    activateImportMode(button.dataset.importMode);
  });
});
document.querySelectorAll('[data-import-mode-option]').forEach(button=>{
  button.addEventListener('click',()=>{
    activateImportMode(button.dataset.importModeOption);
  });
});
const accountBarangaySelect=document.querySelector('[data-account-barangay]');
const accountBarangayLabel=document.querySelector('[data-account-barangay-label]');
const accountRoleSelect=document.getElementById('new-account-role');
const accountOfficeField=document.getElementById('new-account-office-field');
const accountOfficeInput=document.getElementById('new-account-office');
const officePresets={
  staff:['MENRO (Environment & Sanitation)'],
  sb_member:['SB Committee on Environment']
};
const syncOfficeField=(roleSelect,officeField,officeInput,datalist,roleChanged=false)=>{
  const role=roleSelect.value;
  const presets=officePresets[role];
  officeField.hidden=!presets;
  if(!presets){
    officeInput.value='';
    datalist.replaceChildren();
    return;
  }
  datalist.replaceChildren(...presets.map(value=>{
    const option=document.createElement('option');
    option.value=value;
    return option;
  }));
  const office=officeInput.value.trim().replace(/\s+/g,' ').toLocaleLowerCase();
  const incompatible=(role==='staff'&&office==='sb committee on environment')
    ||(role==='sb_member'&&['menro','menro (environment & sanitation)'].includes(office));
  if(roleChanged||!office||incompatible)officeInput.value=presets[0];
};
const syncAccountRoleFields=(roleChanged=false)=>{
  if(!accountBarangaySelect||!accountBarangayLabel||!accountRoleSelect)return;
  const isCitizen=accountRoleSelect.value==='citizen';
  accountBarangaySelect.required=isCitizen;
  accountBarangayLabel.textContent=isCitizen?'*':'';
  syncOfficeField(
    accountRoleSelect,
    accountOfficeField,
    accountOfficeInput,
    document.getElementById('new-account-office-options'),
    roleChanged,
  );
};
accountRoleSelect?.addEventListener('change',()=>syncAccountRoleFields(true));
syncAccountRoleFields();
document.querySelectorAll('[data-member-role-select]').forEach(roleSelect=>{
  const memberId=roleSelect.dataset.memberRoleSelect;
  const officeField=document.getElementById(`office-field-${memberId}`);
  const officeInput=document.getElementById(`office-${memberId}`);
  const datalist=document.getElementById(`office-options-${memberId}`);
  if(!officeField||!officeInput||!datalist)return;
  roleSelect.addEventListener('change',()=>syncOfficeField(roleSelect,officeField,officeInput,datalist,true));
  syncOfficeField(roleSelect,officeField,officeInput,datalist);
});
@if($errors->has('personnel_import_file') || $errors->has('account_import'))
document.addEventListener('DOMContentLoaded',()=>{
  document.getElementById('importAccounts')?.showModal();
  document.querySelector('[data-import-mode="personnel"]')?.click();
});
@endif
@if($errors->has('resident_registry_file'))
document.addEventListener('DOMContentLoaded',()=>{
  document.getElementById('importAccounts')?.showModal();
  document.querySelector('[data-import-mode="rbi"]')?.click();
});
@endif
@if($errors->hasAny(['role','id_number','full_name','email','birthdate','barangay','office_or_committee']))
document.addEventListener('DOMContentLoaded',()=>document.getElementById('addAccount')?.showModal());
@endif
@foreach($members as $member)
@if(request()->query('edit_member') == $member->id)
document.addEventListener('DOMContentLoaded',()=>{
  document.getElementById('edit-{{ $member->id }}')?.showModal();
  const url=new URL(window.location.href);
  url.searchParams.delete('edit_member');
  window.history.replaceState(window.history.state,'',url);
});
@endif
@if(old('change_password_member_id') == $member->id && $errors->getBag('changePassword')->any())
document.addEventListener('DOMContentLoaded',()=>document.getElementById('change-password-{{ $member->id }}')?.showModal());
@endif
@endforeach
</script>
@endpush
@endsection
