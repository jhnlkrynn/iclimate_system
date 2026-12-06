<?php

namespace Tests\Feature\Sqa20261205;

use App\Models\FarmerProfile;
use App\Models\Notification;
use App\Models\PlantingAdvisory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** SQA run 2026-12-05: TC-PAD-008. Approve sets Approved; publishing is a separate step. */
class AdvisoryApprovalTest extends TestCase
{
    use RefreshDatabase;

    public function test_TC_PAD_008_approve_sets_approved_and_publish_is_a_separate_step(): void
    {
        $mao = User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE, 'privacy_agreed_at' => now()]);
        $farmer = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'barangay' => 'Cumba', 'privacy_agreed_at' => now()]);
        FarmerProfile::create(['user_id' => $farmer->id, 'full_name' => $farmer->name, 'barangay' => 'Cumba', 'farm_type' => 'Irrigated']);
        $advisory = PlantingAdvisory::factory()->create(['type' => 'Planting', 'title' => 'QA generated advisory', 'content' => 'Prepare seedbeds.', 'advisory_type' => 'planting',
            'status' => PlantingAdvisory::STATUS_PENDING_REVIEW, 'target_barangay' => null, 'target_scope' => 'municipality', 'valid_from' => now()->subDay(), 'valid_until' => now()->addWeek(), 'posted_by' => $mao->id]);

        // Review, then Approve.
        $this->actingAs($mao)->get(route('planting-advisories.edit', $advisory))->assertOk()->assertSee('value="approved"', false)->assertDontSee('Approve and Publish');
        $this->actingAs($mao)->from(route('planting-advisories.index'))->post(route('management.advisories.approve', $advisory))
            ->assertRedirect()->assertSessionHas('success', 'Advisory approved. Publish it when farmers should see it.');

        $advisory->refresh();
        $this->assertSame('approved', $advisory->status);
        $this->assertSame('Approved', $advisory->statusLabel());
        $this->assertSame($mao->id, (int) $advisory->approved_by);
        $this->assertNotNull($advisory->approved_at);
        $this->assertNull($advisory->published_at);
        $this->assertSame(0, Notification::query()->where('user_id', $farmer->id)->count(), 'approving alerts nobody');
        $this->assertFalse(PlantingAdvisory::query()->published()->whereKey($advisory->id)->exists(), 'farmers do not see it yet');
        $this->assertDatabaseHas('system_logs', ['action' => 'Approved Plantingadvisory', 'user_id' => $mao->id]);

        // The staff list offers Publish for it.
        $this->actingAs($mao)->get(route('planting-advisories.index', ['show' => 'pending']))->assertOk()
            ->assertSee('QA generated advisory')->assertSee(route('management.advisories.publish', $advisory), false);

        // Publish is the separate step that shows it and alerts the farmers.
        $this->actingAs($mao)->from(route('planting-advisories.index'))->post(route('management.advisories.publish', $advisory))->assertRedirect();
        $advisory->refresh();
        $this->assertSame('published', $advisory->status);
        $this->assertNotNull($advisory->published_at);
        $this->assertSame(1, Notification::query()->where('user_id', $farmer->id)->where('type', 'Advisory')->count());
    }

    public function test_the_edit_form_approve_button_also_only_approves(): void
    {
        $mao = User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE, 'privacy_agreed_at' => now()]);
        $advisory = PlantingAdvisory::factory()->create(['type' => 'Planting', 'title' => 'Form advisory', 'content' => 'Body', 'advisory_type' => 'planting', 'severity' => 'moderate',
            'status' => PlantingAdvisory::STATUS_PENDING_REVIEW, 'target_barangay' => null, 'target_scope' => 'municipality', 'posted_by' => $mao->id]);

        $this->actingAs($mao)->put(route('planting-advisories.update', $advisory), [
            'title' => 'Form advisory', 'message' => 'Body', 'advisory_type' => 'planting', 'severity' => 'moderate', 'status' => 'approved',
            'valid_until' => now()->addWeek()->toDateString(),
        ])->assertRedirect()->assertSessionHas('success', 'Advisory approved. Publish it when farmers should see it.');

        $this->assertSame('approved', $advisory->fresh()->status);
        $this->assertNull($advisory->fresh()->published_at);
    }
}
