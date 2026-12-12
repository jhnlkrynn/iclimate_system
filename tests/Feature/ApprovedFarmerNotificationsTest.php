<?php

namespace Tests\Feature;

use App\Models\AssociationChairmanAssignment;
use App\Models\AssociationReportingPeriod;
use App\Models\AssociationYieldReport;
use App\Models\FarmerOrganization;
use App\Models\Notification;
use App\Models\PlantingAdvisory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A farmer the MAO approved has the status "Approved" (not "Active"): they must get published-advisory alerts,
 * notifications sent to farmers and chairman reminders. Pending and Rejected farmers must not.
 */
class ApprovedFarmerNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private function farmer(string $status): User
    {
        return User::factory()->farmer()->create(['status' => $status, 'barangay' => 'Prenza']);
    }

    /** @param  array<string, User>  $farmers */
    private function assertOnlyWithAccessGot(array $farmers, string $title): void
    {
        foreach ($farmers as $status => $farmer) {
            $expected = in_array($status, [User::STATUS_ACTIVE, User::STATUS_APPROVED], true) ? 1 : 0;
            $this->assertSame($status, $farmer->fresh()->getRawOriginal('status'), 'the stored status');
            $this->assertSame($expected, Notification::query()->where('user_id', $farmer->id)->where('title', $title)->count(), $status);
        }
    }

    /** @return array<string, User> */
    private function farmers(): array
    {
        return collect([User::STATUS_APPROVED, User::STATUS_ACTIVE, User::STATUS_PENDING, User::STATUS_REJECTED])
            ->mapWithKeys(fn (string $s): array => [$s => $this->farmer($s)])->all();
    }

    public function test_approved_farmers_get_published_advisory_alerts(): void
    {
        $farmers = $this->farmers();
        $mao = User::factory()->maoHead()->create();
        $advisory = PlantingAdvisory::query()->create([
            'title' => 'Planting Advisory', 'content' => 'Rain is expected.', 'message' => 'Rain is expected.', 'summary' => 'Rain is expected.',
            'type' => 'Planting', 'advisory_type' => 'planting', 'severity' => 'low', 'target_scope' => 'municipality',
            'source' => 'MAO-Reviewed Advisory', 'status' => PlantingAdvisory::STATUS_PENDING_REVIEW,
            'valid_from' => now()->subDay(), 'valid_until' => now()->addWeek(), 'posted_by' => $mao->id,
        ]);

        $this->actingAs($mao)->post(route('management.advisories.publish', $advisory))->assertRedirect();

        $this->assertOnlyWithAccessGot($farmers, __('farmer.advisories_page.alert_title_lian', [], 'en'));
    }

    public function test_approved_farmers_get_alerts_the_mao_sends(): void
    {
        $farmers = $this->farmers();

        $this->actingAs(User::factory()->maoHead()->create())->post(route('mao.alerts.store'), [
            'title' => 'Typhoon Warning', 'type' => array_key_first(\App\Services\Advisories\AdvisoryAlertService::TYPES), 'confirm_typhoon' => '1',
            'severity' => 'high', 'message' => 'Stay safe.', 'recipients' => 'barangays', 'barangays' => ['Prenza'], 'send' => 'now',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertOnlyWithAccessGot($farmers, __('farmer.advisories_page.alert_title', [], 'en'));
    }

    public function test_approved_farmers_get_notifications_sent_to_farmers(): void
    {
        $farmers = $this->farmers();

        $this->actingAs(User::factory()->maoHead()->create())->post(route('notifications.store'), [
            'recipient_scope' => 'farmers', 'title' => 'Training on Friday', 'message' => 'At the MAO office.', 'type' => 'Announcement',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertOnlyWithAccessGot($farmers, 'Training on Friday');
    }

    public function test_approved_chairmen_get_scheduled_and_manual_reminders(): void
    {
        $chairman = $this->farmer(User::STATUS_APPROVED);
        $pending = $this->farmer(User::STATUS_PENDING);
        $association = FarmerOrganization::query()->create(['name' => 'Prenza Farmers', 'barangay' => 'Prenza']);
        $other = FarmerOrganization::query()->create(['name' => 'Second Farmers', 'barangay' => 'Prenza']);
        AssociationChairmanAssignment::query()->create(['farmer_organization_id' => $association->id, 'user_id' => $chairman->id, 'status' => 'active']);
        AssociationChairmanAssignment::query()->create(['farmer_organization_id' => $other->id, 'user_id' => $pending->id, 'status' => 'active']);
        $period = AssociationReportingPeriod::query()->create(['period_key' => '2026-wet', 'label' => 'Wet 2026', 'reporting_year' => 2026, 'due_at' => now()->subDays(2), 'required' => true]);
        $count = fn (User $u): int => Notification::query()->where('user_id', $u->id)->where('category', 'association_reporting')->count();

        $this->artisan('associations:send-reminders')->assertSuccessful();
        $this->assertSame([1, 0], [$count($chairman), $count($pending)], 'scheduled');

        $report = AssociationYieldReport::query()->create(['farmer_organization_id' => $association->id, 'reporting_period_id' => $period->id, 'status' => 'draft']);
        $this->actingAs(User::factory()->maoHead()->create())->post(route('mao.association-reports.reports.remind', $report))->assertRedirect();
        $this->assertSame(2, $count($chairman), 'manual');
    }
}
