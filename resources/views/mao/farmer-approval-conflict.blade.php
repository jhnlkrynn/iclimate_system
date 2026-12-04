{{-- SQA 2026-12-04 (TC-APR-007): shown (HTTP 409) when another staff member already decided this sign-up. --}}
<x-app-layout>
    <x-slot:title>Already reviewed</x-slot:title>
    <div class="mfd itd itp" data-farmer-approval-conflict>
        <x-shared.page-header kicker="Account Requests" title="Already reviewed" :lede="$message" />
        <section class="mfd-card p-4">
            <p class="mb-3">Nothing was changed by your action.</p>
            <a class="btn btn-primary" href="{{ route('mao.farmer-approvals.index') }}">Back to Account Requests</a>
        </section>
    </div>
</x-app-layout>
