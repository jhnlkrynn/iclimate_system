<x-app-layout>
    <x-slot:title>Account Request · {{ $farmer->name }}</x-slot:title>
    <div class="mfd itd itp">
        @php
            $appStatus = $farmer->applicationStatus();
            $statusBadgeClass = match (strtolower($appStatus)) {
                'approved' => 'bg-success-subtle text-success-emphasis border border-success-subtle',
                'rejected' => 'bg-danger-subtle text-danger-emphasis border border-danger-subtle',
                default => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
            };
            $backUrl = route('mao.farmer-approvals.index', ['show' => strtolower($appStatus) === 'approved' ? 'approved' : strtolower($farmer->status)]);
        @endphp

        <x-rd.staff-hero kicker="Municipal farmer registry" :title="$farmer->name" lede="Account request details, submitted farms, and review history.">
            <x-slot:chips>
                <span class="rd-staff-chip">{{ $appStatus }}</span>
            </x-slot:chips>
        </x-rd.staff-hero>

        <div class="rd-fa-panel">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                <span class="badge rounded-pill px-3 py-2 {{ $statusBadgeClass }}">{{ $appStatus }}</span>
                <a class="btn btn-outline-primary btn-sm" href="{{ $backUrl }}">Back to Account Requests</a>
            </div>

            <section class="bg-white border rounded-4 p-4 mb-4" aria-labelledby="accountDetailsHeading">
                <h2 id="accountDetailsHeading" class="h5 fw-bold mb-3">Account Request</h2>
                <dl class="row g-3 mb-0">
                    <dt class="col-sm-3 text-muted fw-semibold">Application status</dt>
                    <dd class="col-sm-9 mb-0">{{ $appStatus }}</dd>

                    <dt class="col-sm-3 text-muted fw-semibold">Barangay</dt>
                    <dd class="col-sm-9 mb-0">{{ $farmer->barangay ?: 'Barangay: not set yet' }}</dd>

                    <dt class="col-sm-3 text-muted fw-semibold">Email</dt>
                    <dd class="col-sm-9 mb-0">{{ $farmer->email }}</dd>

                    <dt class="col-sm-3 text-muted fw-semibold">Contact number</dt>
                    <dd class="col-sm-9 mb-0">{{ $farmer->contact_number ?: $farmer->farmerProfile?->contact_number ?: 'Not supplied' }}</dd>

                    <dt class="col-sm-3 text-muted fw-semibold">Registered</dt>
                    <dd class="col-sm-9 mb-0">{{ $farmer->created_at?->timezone('Asia/Manila')->format('M d, Y H:i') }}</dd>

                    <dt class="col-sm-3 text-muted fw-semibold">Reviewed</dt>
                    <dd class="col-sm-9 mb-0">{{ $farmer->reviewed_at?->timezone('Asia/Manila')->format('M d, Y H:i') ?: $farmer->approved_at?->timezone('Asia/Manila')->format('M d, Y H:i') ?: ($farmer->status === \App\Models\User::STATUS_PENDING ? 'Awaiting review' : 'Not recorded') }} {{ $farmer->accountReviewer?->name ?: $farmer->approver?->name }}</dd>
                </dl>

                @if ($farmer->resubmission_note)
                    <div class="alert alert-info mt-3 mb-0"><strong>Submitted corrections:</strong> {{ $farmer->resubmission_note }}</div>
                @endif
                @if ($farmer->rejection_reason)
                    <div class="alert alert-danger mt-3 mb-0"><strong>Previous rejection reason:</strong> {{ $farmer->rejection_reason }}</div>
                @endif
            </section>

            @if ($farmer->relationLoaded('farms') && $farmer->farms->isNotEmpty())
                <section class="bg-white border rounded-4 p-4 mb-4" data-account-farms>
                    <h2 class="h5 fw-bold mb-3">Submitted Farms</h2>
                    <div class="d-flex flex-column gap-3">
                        @foreach ($farmer->farms as $farm)
                            <article class="border rounded-3 p-3 bg-light-subtle">
                                <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
                                    <div>
                                        <strong>{{ $farm->farm_name }}</strong>
                                        <span class="text-muted">· {{ $farm->barangay ?: 'No barangay' }} · {{ \App\Support\FarmSize::describe($farm)['text'] }} · {{ $farm->farm_type ?: 'Not set' }}</span>
                                    </div>
                                    @if ($farm->isApproved())
                                        <span class="badge bg-success">Approved</span>
                                    @elseif ($farm->isRejected())
                                        <span class="badge bg-danger">Rejected</span>
                                    @else
                                        <span class="badge bg-warning text-dark">Pending MAO review</span>
                                    @endif
                                </div>
                                @if ($farm->rejection_reason)
                                    <p class="small text-danger mb-2 mt-1">Reason: {{ $farm->rejection_reason }}</p>
                                @endif
                                @if (! $farm->isApproved())
                                    <div class="mt-3 d-flex flex-wrap gap-2 align-items-center">
                                        <form method="POST" action="{{ route('mao.farm-verification.approve', $farm) }}">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-success">Approve Farm</button>
                                        </form>
                                        <form method="POST" action="{{ route('mao.farm-verification.reject', $farm) }}" class="d-flex gap-2">
                                            @csrf
                                            <input type="text" name="reason" class="form-control form-control-sm" placeholder="Rejection reason (required)" minlength="3" maxlength="500" required>
                                            <button type="submit" class="btn btn-sm btn-outline-danger text-nowrap">Reject Farm</button>
                                        </form>
                                    </div>
                                @endif
                            </article>
                        @endforeach
                    </div>
                </section>
            @endif

            @if ($farmer->hasApplicationAccess())
                <section class="bg-white border rounded-4 p-4 mb-4" data-account-recovery>
                    <h2 class="h5 fw-bold mb-3">Account recovery</h2>
                    @if (session('recovery_code'))
                        <p class="alert alert-warning" role="status">Recovery code: <strong data-recovery-code>{{ session('recovery_code') }}</strong>. It is shown only now.</p>
                    @endif
                    <p class="small text-muted mb-3">Use this when the farmer cannot sign in or their password is not safe. First check that it is really them. The farmer enters the code at <strong>{{ route('password.reset', ['token' => 'code']) }}</strong>.</p>
                    <form method="POST" action="{{ route('mao.farmer-approvals.recovery-code', $farmer) }}">
                        @csrf
                        <label for="verificationMethod" class="form-label">How you checked who they are</label>
                        <select id="verificationMethod" name="verification_method" class="form-select mb-2" required>
                            @foreach (\App\Services\Accounts\AccountRecovery::VERIFICATION_METHODS as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                        </select>
                        <label for="recoveryNote" class="form-label">Note (optional)</label>
                        <input id="recoveryNote" name="note" maxlength="300" class="form-control mb-2">
                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" id="identityConfirmed" name="identity_confirmed" value="1" required>
                            <label class="form-check-label" for="identityConfirmed">I checked that this is the account owner.</label>
                        </div>
                        <x-input-error :messages="$errors->get('verification_method')" />
                        <x-input-error :messages="$errors->get('identity_confirmed')" />
                        <button class="btn btn-warning">Give a one-time recovery code</button>
                    </form>
                </section>
            @endif

            <section class="bg-white border rounded-4 p-4 mb-4" aria-labelledby="reviewHistoryHeading">
                <h2 id="reviewHistoryHeading" class="h5 fw-bold mb-3">Review history</h2>
                @forelse ($farmer->accountReviews as $review)
                    <article class="border rounded-3 p-3 mb-2 bg-light-subtle">
                        <strong>{{ $review->decision }}</strong> · {{ $review->reviewer?->name }} · {{ $review->created_at->timezone('Asia/Manila')->format('M d, Y H:i') }}
                        @if ($review->reason)<p class="mb-0 mt-1">{{ $review->reason }}</p>@endif
                        @if (data_get($review->application, 'resubmission_note'))<p class="mb-0 mt-1">{{ data_get($review->application, 'resubmission_note') }}</p>@endif
                    </article>
                @empty
                    <p class="text-muted mb-0">Earlier decisions retain their existing account and audit records.</p>
                @endforelse
            </section>

            <div class="d-flex justify-content-start">
                <a class="btn btn-outline-primary" href="{{ $backUrl }}">Back to Account Requests</a>
            </div>
        </div>
    </div>
</x-app-layout>
