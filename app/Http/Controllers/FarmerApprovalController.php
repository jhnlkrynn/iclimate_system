<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Accounts\FarmerAccountReviewService;
use App\Support\LianBarangays;
use App\Support\MaoScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class FarmerApprovalController extends Controller
{
    private function authorizeStaff(Request $request): void
    {
        abort_unless($request->user()?->isMao() && $request->user()->hasApplicationAccess(), 403);
    }

    private function authorizeFarmerBarangay(Request $request, User $farmer): void
    {
        $barangay = $farmer->barangay ?: $farmer->farmerProfile?->barangay;
        abort_unless(MaoScope::canManageBarangay($barangay, $request->user()), 403);
    }

    public function index(Request $request): View
    {
        $this->authorizeStaff($request);
        $show = in_array($request->query('show'), ['pending', 'approved', 'rejected'], true) ? $request->query('show') : 'pending';
        $allowedBarangays = MaoScope::barangays($request->user()) ?? LianBarangays::all();
        $barangay = in_array($request->query('barangay'), $allowedBarangays, true) ? $request->query('barangay') : null;
        $search = mb_substr(trim((string) $request->query('search')), 0, 120);
        $applyScopeWithUnsetBarangay = function ($q) use ($request): void {
            $covered = MaoScope::barangays($request->user());
            if ($covered !== null) {
                $q->where(fn ($scoped) => $scoped->whereIn('barangay', $covered)->orWhereNull('barangay')->orWhere('barangay', ''));
            }
        };

        $query = User::query()->where('role', User::ROLE_FARMER)
            ->with(['farmerProfile', 'accountReviewer:id,name', 'approver:id,name'])
            ->when($barangay, fn ($q) => $q->where('barangay', $barangay))
            ->when($search !== '', fn ($q) => $q->where(fn ($terms) => $terms->where('name', 'like', '%'.$search.'%')->orWhere('email', 'like', '%'.$search.'%')));
        $applyScopeWithUnsetBarangay($query);
        $query = match ($show) {
            'approved' => $query->whereIn('status', [User::STATUS_ACTIVE, User::STATUS_APPROVED])->latest('approved_at'),
            'rejected' => $query->where('status', User::STATUS_REJECTED)->latest(FarmerAccountReviewService::available() ? 'reviewed_at' : 'updated_at'),
            default => $query->where('status', User::STATUS_PENDING)->oldest('created_at'),
        };

        $pendingQuery = User::query()->where('role', User::ROLE_FARMER)->where('status', User::STATUS_PENDING);
        $applyScopeWithUnsetBarangay($pendingQuery);

        // 2026-11 Figma redesign: approved / rejected totals for the summary tiles, in the same scope as the list.
        $countStatus = function (array $statuses) use ($applyScopeWithUnsetBarangay): int {
            $q = User::query()->where('role', User::ROLE_FARMER)->whereIn('status', $statuses);
            $applyScopeWithUnsetBarangay($q);

            return $q->count();
        };

        return view('mao.farmer-approvals', [
            'show' => $show, 'barangay' => $barangay, 'search' => $search, 'barangays' => $allowedBarangays,
            'users' => $query->paginate(CrudController::PER_PAGE)->withQueryString(),
            'pendingCount' => $pendingQuery->count(),
            'approvedCount' => $countStatus([User::STATUS_ACTIVE, User::STATUS_APPROVED]),
            'rejectedCount' => $countStatus([User::STATUS_REJECTED]),
        ]);
    }

    public function show(Request $request, User $user): View
    {
        $this->authorizeStaff($request);
        abort_unless($user->role === User::ROLE_FARMER, 404);
        $this->authorizeFarmerBarangay($request, $user);
        $user->load(['farmerProfile', 'accountReviewer', 'approver']);
        if (\App\Support\ActiveFarm::available()) {
            $user->load(['farms' => fn ($q) => $q->active()->with(['organization', 'boundary', 'verifier'])->orderByDesc('is_primary')->orderBy('id')]);
        }
        // Before the review-history migration there is no history to show (the page still opens).
        FarmerAccountReviewService::available() ? $user->load('accountReviews.reviewer') : $user->setRelation('accountReviews', collect());

        return view('mao.farmer-account-request', ['farmer' => $user]);
    }

    /**
     * SQA 2026-12-04 (TC-APR-007): two staff acting on the same sign-up. The review service keeps only the first
     * decision (409); the second reviewer used to land on the generic "Oops! An Error Occurred" page. Now they are sent
     * a plain page (still HTTP 409, so the conflict stays visible to callers) that says who already decided, or that the
     * farmer changed the application, with a link back to the list. Nothing is saved.
     */
    private function alreadyReviewed(Request $request, User $user, \Closure $decide): ?\Symfony\Component\HttpFoundation\Response
    {
        try {
            $decide();

            return null;
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            if ($e->getStatusCode() !== 409) {
                throw $e;
            }
        }
        $fresh = User::withDeleted()->find($user->id);
        $last = \App\Models\FarmerAccountReview::query()->with('reviewer:id,name')->where('user_id', $user->id)->latest('id')->first();
        $message = $fresh !== null && $fresh->status === User::STATUS_PENDING
            ? 'Not saved: '.$user->name.' updated the application while you were reviewing it. Open it again to review the new version.'
            : 'Already reviewed: '.$user->name.' was already '.strtolower((string) ($last?->decision ?? $fresh?->status ?? 'reviewed'))
                .($last?->reviewer ? ' by '.$last->reviewer->name : '').'. Your action was not saved.';

        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 409);
        }

        return response()->view('mao.farmer-approval-conflict', ['message' => $message], 409);
    }

    public function approve(Request $request, User $user, FarmerAccountReviewService $reviews): \Symfony\Component\HttpFoundation\Response
    {
        $this->authorizeStaff($request);
        $this->authorizeFarmerBarangay($request, $user);
        if (! FarmerAccountReviewService::available()) {
            return back()->with('error', FarmerAccountReviewService::NOT_READY_MESSAGE);
        }
        $data = $request->validate(['revision' => ['nullable', 'integer', 'min:0']]);
        if (($conflict = $this->alreadyReviewed($request, $user, fn () => $reviews->decide($request, $user->id, User::STATUS_APPROVED, (int) ($data['revision'] ?? 0)))) !== null) {
            return $conflict;
        }

        return back()->with('success', $user->name.' can now log in.');
    }

    public function reject(Request $request, User $user, FarmerAccountReviewService $reviews): \Symfony\Component\HttpFoundation\Response
    {
        $this->authorizeStaff($request);
        $this->authorizeFarmerBarangay($request, $user);
        if (! FarmerAccountReviewService::available()) {
            return back()->with('error', FarmerAccountReviewService::NOT_READY_MESSAGE);
        }
        $data = $request->validate([
            'revision' => ['nullable', 'integer', 'min:0'],
            'reason' => ['required', 'string', Rule::in(array_keys((array) config('user_rejection.reasons', [])))],
            'note' => ['nullable', 'required_if:reason,other', 'string', 'max:400', ...($request->input('reason') === 'other' ? ['min:'.(int) config('user_rejection.other_min_length', 10)] : [])],
        ]);
        if (($conflict = $this->alreadyReviewed($request, $user, fn () => $reviews->decide($request, $user->id, User::STATUS_REJECTED, (int) ($data['revision'] ?? 0), $data['reason'], $data['note'] ?? null))) !== null) {
            return $conflict;
        }

        return back()->with('success', $user->name.'\'s registration was rejected.');
    }

    /**
     * MAO-assisted account recovery: after checking the person, any active MAO Staff member gives them a one-time code
     * (AccountRecovery). The code is shown here once; the audit log records who, how they checked, and when.
     */
    public function recoveryCode(Request $request, User $user): RedirectResponse
    {
        $this->authorizeStaff($request);
        abort_unless($user->role === User::ROLE_FARMER && $user->hasApplicationAccess(), 404);
        $this->authorizeFarmerBarangay($request, $user);
        $data = $request->validate([
            'verification_method' => ['required', Rule::in(array_keys(\App\Services\Accounts\AccountRecovery::VERIFICATION_METHODS))],
            'identity_confirmed' => ['accepted'],
            'note' => ['nullable', 'string', 'max:300'],
        ]);
        $code = \App\Services\Accounts\AccountRecovery::issueCode($user, $request->user(), $data['verification_method'], $data['note'] ?? null, $request);

        return back()->with('recovery_code', $code)
            ->with('success', 'Give this code only to '.$user->name.'. It works once, for '.(int) config('auth.passwords.users.expire', 60).' minutes, at '.route('password.reset', ['token' => 'code']).'.');
    }

    public function reconsider(Request $request, User $user, FarmerAccountReviewService $reviews): RedirectResponse
    {
        $this->authorizeStaff($request);
        $this->authorizeFarmerBarangay($request, $user);
        if (! FarmerAccountReviewService::available()) {
            return back()->with('error', FarmerAccountReviewService::NOT_READY_MESSAGE);
        }
        $request->validate(['revision' => ['nullable', 'integer', 'min:0'], 'resubmission_note' => ['required', 'string', 'min:10', 'max:2000']]);
        $reviews->resubmit($request, $user->id);

        return back()->with('success', 'Application returned to Pending for a new review.');
    }
}
