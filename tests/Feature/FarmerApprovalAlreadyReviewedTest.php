<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** SQA 2026-12-04 (TC-APR-007): the second reviewer is told the sign-up was already reviewed; the first decision stays. */
class FarmerApprovalAlreadyReviewedTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['*' => Http::response([], 500)]);
    }

    public function test_second_reviewer_sees_already_reviewed_and_nothing_changes(): void
    {
        $a = User::factory()->maoPersonnel()->create(['name' => 'QA-Staff A']);
        $b = User::factory()->maoPersonnel()->create(['name' => 'QA-Staff B']);
        $farmer = User::factory()->farmer()->create(['name' => 'QA-Juan', 'status' => User::STATUS_PENDING]);
        $revision = (int) $farmer->registration_revision;

        $this->actingAs($a)->post(route('mao.farmer-approvals.approve', $farmer), ['revision' => $revision])->assertSessionHas('success');

        $this->actingAs($b)->from(route('mao.farmer-approvals.show', $farmer))
            ->post(route('mao.farmer-approvals.reject', $farmer), ['revision' => $revision, 'reason' => array_key_first((array) config('user_rejection.reasons'))])
            ->assertRedirect(route('mao.farmer-approvals.index'))
            ->assertSessionHas('error', 'Already reviewed: QA-Juan was already approved by QA-Staff A. Your action was not saved.');

        $this->assertSame(User::STATUS_APPROVED, $farmer->fresh()->status);
        $this->actingAs($b)->get(route('mao.farmer-approvals.index'))->assertOk()->assertSee('Already reviewed: QA-Juan was already approved by QA-Staff A.');
    }
}
