<?php

namespace Tests\Feature\TestCaseDoc;

use App\Models\Advisory;
use App\Models\AdvisoryFeedback;
use App\Models\FarmerProfile;
use App\Models\Notification;
use App\Models\PlantingAdvisory;
use App\Models\SystemLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Section10AdvisoriesTest extends TestCase
{
    use RefreshDatabase;

    private function mao(): User
    {
        return User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE, 'privacy_agreed_at' => now()]);
    }

    private function farmer(string $barangay = 'Balibago'): User
    {
        $u = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'barangay' => $barangay, 'privacy_agreed_at' => now()]);
        FarmerProfile::create(['user_id' => $u->id, 'full_name' => $u->name, 'barangay' => $barangay]);

        return $u;
    }

    private function validAlertPayload(): array
    {
        return [
            'title' => 'Valid Alert',
            'type' => 'general',
            'severity' => 'low',
            'message' => 'Valid message body.',
            'recipients' => 'all',
            'send' => 'now',
        ];
    }

    public function test_TC_ALR_001(): void
    {
        $mao = $this->mao();
        $fBal = $this->farmer('Balibago');
        $fKap = $this->farmer('Kapito');

        $this->actingAs($mao)->post(route('mao.alerts.store'), [
            'title' => 'Typhoon Warning',
            'type' => 'typhoon',
            'severity' => 'high',
            'message' => 'Secure your rice fields immediately.',
            'recipients' => 'all',
            'send' => 'now',
            'confirm_typhoon' => '1',
        ])->assertRedirect();

        $this->assertTrue(Notification::where('user_id', $fBal->id)->exists());
        $this->assertTrue(Notification::where('user_id', $fKap->id)->exists());
    }

    public function test_TC_ALR_002(): void
    {
        $mao = $this->mao();
        $fBal = $this->farmer('Balibago');
        $fCum = $this->farmer('Cumba');
        $fKap = $this->farmer('Kapito');

        $this->actingAs($mao)->post(route('mao.alerts.store'), [
            'title' => 'Rain Alert',
            'type' => 'flood',
            'severity' => 'moderate',
            'message' => 'Heavy rain expected.',
            'recipients' => 'barangays',
            'barangays' => ['Balibago', 'Cumba'],
            'send' => 'now',
        ])->assertRedirect();

        $this->assertSame(1, Notification::where('user_id', $fBal->id)->count());
        $this->assertSame(1, Notification::where('user_id', $fCum->id)->count());
        $this->assertSame(0, Notification::where('user_id', $fKap->id)->count());
    }

    public function test_TC_ALR_003(): void
    {
        $mao = $this->mao();
        $this->actingAs($mao)->post(route('mao.alerts.store'), [
            'title' => 'Scheduled Alert',
            'type' => 'general',
            'severity' => 'low',
            'message' => 'Scheduled notice.',
            'recipients' => 'all',
            'send' => 'later',
            'scheduled_for' => now('Asia/Manila')->addDay()->setTime(7, 0)->format('Y-m-d\TH:i'),
        ])->assertRedirect();

        $this->assertNotNull(PlantingAdvisory::where('title', 'Scheduled Alert')->first());
    }

    public function test_TC_ALR_004(): void
    {
        $mao = $this->mao();
        $this->actingAs($mao)->from(route('mao.alerts.index'))->post(route('mao.alerts.store'), [
            'send' => 'later',
            'scheduled_for' => now('Asia/Manila')->subDay()->format('Y-m-d\TH:i'),
        ] + $this->validAlertPayload())->assertSessionHasErrors('scheduled_for');
    }

    public function test_TC_ALR_005(): void
    {
        $mao = $this->mao();
        $this->actingAs($mao)->from(route('mao.alerts.index'))->post(route('mao.alerts.store'), [
            'send' => 'later',
            'scheduled_for' => '',
        ] + $this->validAlertPayload())->assertSessionHasErrors('scheduled_for');
    }

    public function test_TC_ALR_006(): void
    {
        $mao = $this->mao();
        $this->actingAs($mao)->from(route('mao.alerts.index'))->post(route('mao.alerts.store'), [
            'title' => '',
        ] + $this->validAlertPayload())->assertSessionHasErrors('title');
    }

    public function test_TC_ALR_007(): void
    {
        $mao = $this->mao();
        $this->actingAs($mao)->post(route('mao.alerts.store'), [
            'title' => str_repeat('T', 255),
        ] + $this->validAlertPayload())->assertRedirect();
        $this->actingAs($mao)->from(route('mao.alerts.index'))->post(route('mao.alerts.store'), [
            'title' => str_repeat('T', 256),
        ] + $this->validAlertPayload())->assertSessionHasErrors('title');
    }

    public function test_TC_ALR_008(): void
    {
        $mao = $this->mao();
        $this->actingAs($mao)->from(route('mao.alerts.index'))->post(route('mao.alerts.store'), [
            'message' => '',
        ] + $this->validAlertPayload())->assertSessionHasErrors('message');
    }

    public function test_TC_ALR_009(): void
    {
        $mao = $this->mao();
        $this->actingAs($mao)->from(route('mao.alerts.index'))->post(route('mao.alerts.store'), [
            'message' => str_repeat('M', 5001),
        ] + $this->validAlertPayload())->assertSessionHasErrors('message');
    }

    public function test_TC_ALR_010(): void
    {
        $mao = $this->mao();
        $this->actingAs($mao)->from(route('mao.alerts.index'))->post(route('mao.alerts.store'), [
            'recommended_action' => str_repeat('A', 2001),
        ] + $this->validAlertPayload())->assertSessionHasErrors('recommended_action');
    }

    public function test_TC_ALR_011(): void
    {
        $mao = $this->mao();
        $this->actingAs($mao)->from(route('mao.alerts.index'))->post(route('mao.alerts.store'), [
            'type' => 'earthquake',
        ] + $this->validAlertPayload())->assertSessionHasErrors('type');
    }

    public function test_TC_ALR_012(): void
    {
        $mao = $this->mao();
        $this->actingAs($mao)->from(route('mao.alerts.index'))->post(route('mao.alerts.store'), [
            'severity' => 'extreme',
        ] + $this->validAlertPayload())->assertSessionHasErrors('severity');
    }

    public function test_TC_ALR_013(): void
    {
        $mao = $this->mao();
        $this->actingAs($mao)->from(route('mao.alerts.index'))->post(route('mao.alerts.store'), [
            'recipients' => 'barangays',
            'barangays' => [],
        ] + $this->validAlertPayload())->assertSessionHasErrors('barangays');
    }

    public function test_TC_ALR_014(): void
    {
        $mao = $this->mao();
        $this->actingAs($mao)->from(route('mao.alerts.index'))->post(route('mao.alerts.store'), [
            'recipients' => 'barangays',
            'barangays' => ['Calatagan'],
        ] + $this->validAlertPayload())->assertSessionHasErrors('barangays.0');
    }

    public function test_TC_ALR_015(): void
    {
        $mao = $this->mao();
        $fCum = $this->farmer('Cumba');
        $this->actingAs($mao)->post(route('mao.alerts.store'), [
            'recipients' => 'barangays',
            'barangays' => ['Cumba', 'Cumba'],
        ] + $this->validAlertPayload())->assertRedirect();
        $this->assertSame(1, Notification::where('user_id', $fCum->id)->count());
    }

    public function test_TC_ALR_016(): void
    {
        $mao = $this->mao();
        $this->actingAs($mao)->post(route('mao.alerts.store'), [
            'title' => 'Cancel Me',
            'type' => 'general',
            'severity' => 'low',
            'message' => 'Scheduled notice.',
            'recipients' => 'all',
            'send' => 'later',
            'scheduled_for' => now('Asia/Manila')->addDay()->setTime(7, 0)->format('Y-m-d\TH:i'),
        ])->assertRedirect();
        $scheduled = PlantingAdvisory::where('title', 'Cancel Me')->firstOrFail();
        $batch = data_get($scheduled->metadata, 'alert_batch') ?? (string) $scheduled->id;

        $this->actingAs($mao)->post(route('mao.alerts.cancel', $batch))->assertRedirect();
        $this->assertSame(PlantingAdvisory::STATUS_ARCHIVED, $scheduled->fresh()->status);
    }

    public function test_TC_ALR_017(): void
    {
        $mao = $this->mao();
        $this->actingAs($mao)->post(route('mao.alerts.store'), $this->validAlertPayload())->assertRedirect();
        $sent = PlantingAdvisory::where('title', 'Valid Alert')->firstOrFail();
        $batch = data_get($sent->metadata, 'alert_batch') ?? (string) $sent->id;

        $this->actingAs($mao)->post(route('mao.alerts.cancel', $batch))->assertRedirect();
    }

    public function test_TC_ALR_018(): void
    {
        $mao = $this->mao();
        $this->actingAs($mao)->post(route('mao.alerts.store'), ['title' => 'History Check'] + $this->validAlertPayload())->assertRedirect();
        $this->actingAs($mao)->get(route('mao.alerts.index'))->assertOk()->assertSee('History Check');
    }

    public function test_TC_ALR_019(): void
    {
        $mao = $this->mao();
        $this->actingAs($mao)->post(route('mao.alerts.store'), ['title' => 'Audit Check'] + $this->validAlertPayload())->assertRedirect();
        $this->assertTrue(SystemLog::count() >= 1);
    }

    public function test_TC_ALR_021(): void
    {
        $this->actingAs($this->farmer())->post(route('mao.alerts.store'), ['title' => 'X'])->assertForbidden();
    }

    public function test_TC_PAD_001(): void
    {
        $mao = $this->mao();
        $fKap = $this->farmer('Kapito');
        Advisory::create([
            'title' => 'Kapito Active',
            'content' => 'Kapito advisory body.',
            'type' => 'General',
            'severity' => 'high',
            'status' => 'published',
            'target_scope' => 'barangay',
            'target_barangay' => 'Kapito',
            'start_date' => now()->subDay()->toDateString(),
            'end_date' => now()->addDays(3)->toDateString(),
            'created_by' => $mao->id,
            'posted_by' => $mao->id,
        ]);
        $this->actingAs($fKap)->get(route('planting-advisories.index'))->assertOk()->assertSee('Kapito Active');
    }

    public function test_TC_PAD_002(): void
    {
        $mao = $this->mao();
        $fKap = $this->farmer('Kapito');
        Advisory::create([
            'title' => 'Prenza Only',
            'content' => 'Prenza advisory body.',
            'type' => 'General',
            'severity' => 'high',
            'status' => 'published',
            'target_scope' => 'barangay',
            'target_barangay' => 'Prenza',
            'start_date' => now()->subDay()->toDateString(),
            'end_date' => now()->addDays(3)->toDateString(),
            'created_by' => $mao->id,
            'posted_by' => $mao->id,
        ]);
        $this->actingAs($fKap)->get(route('planting-advisories.index'))->assertOk()->assertDontSee('Prenza Only');
    }

    public function test_TC_PAD_003(): void
    {
        $mao = $this->mao();
        $fKap = $this->farmer('Kapito');
        $adv = Advisory::create([
            'title' => 'Kapito Detail',
            'content' => 'Detailed advisory body.',
            'type' => 'General',
            'severity' => 'high',
            'status' => 'published',
            'target_scope' => 'barangay',
            'target_barangay' => 'Kapito',
            'start_date' => now()->subDay()->toDateString(),
            'end_date' => now()->addDays(3)->toDateString(),
            'created_by' => $mao->id,
            'posted_by' => $mao->id,
        ]);
        $this->actingAs($fKap)->get(route('planting-advisories.index'))->assertOk()->assertSee($adv->title);
    }

    public function test_TC_PAD_004(): void
    {
        $mao = $this->mao();
        $this->actingAs($mao)->post(route('planting-advisories.store'), [
            'title' => 'MAO Advisory',
            'message' => 'Check drainage canals.',
            'advisory_type' => 'planting',
            'severity' => 'moderate',
            'valid_from' => now()->toDateString(),
            'valid_until' => now()->addDays(3)->toDateString(),
        ])->assertRedirect();
        $this->assertDatabaseHas('planting_advisories', ['title' => 'MAO Advisory']);
    }

    public function test_TC_PAD_005(): void
    {
        $mao = $this->mao();
        $this->actingAs($mao)->from(route('management.advisories.index'))->post(route('planting-advisories.store'), [
            'title' => 'Empty Body',
            'message' => '',
            'type' => 'General',
            'severity' => 'medium',
        ])->assertSessionHasErrors();
    }

    public function test_TC_PAD_006(): void
    {
        $mao = $this->mao();
        $this->actingAs($mao)->from(route('management.advisories.index'))->post(route('planting-advisories.store'), [
            'title' => 'Bad Dates',
            'message' => 'Body',
            'type' => 'General',
            'severity' => 'medium',
            'valid_from' => now()->addDays(5)->toDateString(),
            'valid_until' => now()->toDateString(),
        ])->assertSessionHasErrors('valid_until');
    }

    public function test_TC_PAD_007(): void
    {
        $mao = $this->mao();
        $this->actingAs($mao)->from(route('management.advisories.index'))->post(route('planting-advisories.store'), [
            'title' => 'Activity No Date',
            'message' => 'Body',
            'type' => 'MAO Activity',
            'severity' => 'low',
            'activity_date' => '',
        ])->assertSessionHasErrors();
    }

    public function test_TC_PAD_008(): void
    {
        $mao = $this->mao();
        $draft = PlantingAdvisory::create([
            'title' => 'Draft Approve',
            'content' => 'Draft body.',
            'message' => 'Draft body.',
            'type' => 'General',
            'severity' => 'medium',
            'status' => 'draft',
            'barangay' => 'Kapito',
            'created_by' => $mao->id,
            'posted_by' => $mao->id,
        ]);
        $this->actingAs($mao)->post(route('management.advisories.approve', $draft))->assertRedirect();
        $this->assertContains($draft->fresh()->status, ['approved', 'published']);
    }

    public function test_TC_PAD_009(): void
    {
        $mao = $this->mao();
        $draft = Advisory::create([
            'title' => 'Draft Reject Empty',
            'content' => 'Draft body.',
            'type' => 'General',
            'severity' => 'medium',
            'status' => 'draft',
            'barangay' => 'Kapito',
            'created_by' => $mao->id,
            'posted_by' => $mao->id,
        ]);
        $this->actingAs($mao)->from(route('management.advisories.index'))->post(route('management.advisories.reject', $draft), [
            'rejection_reason' => '',
        ])->assertSessionHasErrors();
    }

    public function test_TC_PAD_010(): void
    {
        $mao = $this->mao();
        $draft = Advisory::create([
            'title' => 'Draft Reject Valid',
            'content' => 'Draft body.',
            'type' => 'General',
            'severity' => 'medium',
            'status' => 'draft',
            'barangay' => 'Kapito',
            'created_by' => $mao->id,
            'posted_by' => $mao->id,
        ]);
        $this->actingAs($mao)->post(route('management.advisories.reject', $draft), [
            'rejection_reason' => 'Not applicable right now.',
        ])->assertRedirect();
        $this->assertSame('rejected', $draft->fresh()->status);
    }

    public function test_TC_PAD_011(): void
    {
        $mao = $this->mao();
        $draft = Advisory::create([
            'title' => 'Draft Publish',
            'content' => 'Draft body.',
            'type' => 'General',
            'severity' => 'medium',
            'status' => 'approved',
            'barangay' => 'Kapito',
            'created_by' => $mao->id,
            'posted_by' => $mao->id,
        ]);
        $this->actingAs($mao)->post(route('management.advisories.publish', $draft))->assertRedirect();
        $this->assertSame('published', $draft->fresh()->status);
    }

    public function test_TC_PAD_012(): void
    {
        $mao = $this->mao();
        $adv = Advisory::create([
            'title' => 'Published Archive',
            'content' => 'Body.',
            'type' => 'General',
            'severity' => 'medium',
            'status' => 'published',
            'barangay' => 'Kapito',
            'created_by' => $mao->id,
            'posted_by' => $mao->id,
        ]);
        $this->actingAs($mao)->post(route('management.advisories.archive', $adv))->assertRedirect();
        $this->assertSame('archived', $adv->fresh()->status);
    }

    public function test_TC_PAD_013(): void
    {
        $mao = $this->mao();
        $this->actingAs($mao)->post(route('management.advisories.regenerate'))->assertRedirect();
    }

    public function test_TC_PAD_014(): void
    {
        $mao = $this->mao();
        $this->actingAs($mao)->post(route('planting-advisories.refresh-pagasa'))->assertRedirect();
    }

    public function test_TC_PAD_015(): void
    {
        $mao = $this->mao();
        $adv = PlantingAdvisory::create([
            'title' => 'Editable Adv',
            'content' => 'Old body.',
            'message' => 'Old body.',
            'type' => 'General',
            'severity' => 'low',
            'status' => 'draft',
            'created_by' => $mao->id,
            'posted_by' => $mao->id,
        ]);
        $this->actingAs($mao)->put(route('planting-advisories.update', $adv), [
            'title' => 'Updated Adv',
            'message' => 'New body.',
            'advisory_type' => 'planting',
            'severity' => 'moderate',
        ])->assertRedirect();
        $this->assertSame('Updated Adv', $adv->fresh()->title);
        $this->actingAs($mao)->delete(route('planting-advisories.destroy', $adv))->assertRedirect();
        $this->assertSoftDeleted('planting_advisories', ['id' => $adv->id]);
    }

    public function test_TC_PAD_016(): void
    {
        $fKap = $this->farmer('Kapito');
        $this->actingAs($fKap)->withSession(['locale' => 'fil'])->get(route('planting-advisories.index'))->assertOk();
    }

    public function test_TC_PAD_017(): void
    {
        $mao = $this->mao();
        $fKap = $this->farmer('Kapito');
        PlantingAdvisory::create([
            'title' => 'Expired Adv',
            'content' => 'Old.',
            'message' => 'Old.',
            'type' => 'Planting',
            'advisory_type' => 'planting',
            'severity' => 'high',
            'status' => PlantingAdvisory::STATUS_PUBLISHED,
            'target_scope' => 'barangay',
            'target_barangay' => 'Kapito',
            'valid_from' => now()->subDays(10),
            'valid_until' => now()->subDay(),
            'created_by' => $mao->id,
            'posted_by' => $mao->id,
        ]);
        $this->actingAs($fKap)->get(route('planting-advisories.index'))->assertOk()->assertDontSee('Expired Adv');
    }

    public function test_TC_AFB_001(): void
    {
        $mao = $this->mao();
        $fKap = $this->farmer('Kapito');
        $adv = Advisory::create([
            'title' => 'Kapito Adv',
            'content' => 'Body.',
            'type' => 'General',
            'severity' => 'high',
            'status' => 'published',
            'target_scope' => 'barangay',
            'target_barangay' => 'Kapito',
            'created_by' => $mao->id,
            'posted_by' => $mao->id,
        ]);
        $this->actingAs($fKap)->post(route('planting-advisories.feedback', $adv), [
            'is_helpful' => '1',
            'comment' => 'Very useful alert.',
        ])->assertRedirect();
        $this->assertDatabaseHas('advisory_feedback', ['user_id' => $fKap->id]);
    }

    public function test_TC_AFB_002(): void
    {
        $mao = $this->mao();
        $fKap = $this->farmer('Kapito');
        $adv = Advisory::create([
            'title' => 'Kapito Adv',
            'content' => 'Body.',
            'type' => 'General',
            'severity' => 'high',
            'status' => 'published',
            'created_by' => $mao->id,
            'posted_by' => $mao->id,
        ]);
        $this->actingAs($fKap)->from(route('planting-advisories.index'))->post(route('planting-advisories.feedback', $adv), [
            'is_helpful' => '',
        ])->assertSessionHasErrors('is_helpful');
    }

    public function test_TC_AFB_003(): void
    {
        $mao = $this->mao();
        $fKap = $this->farmer('Kapito');
        $adv = Advisory::create([
            'title' => 'Kapito Adv',
            'content' => 'Body.',
            'type' => 'General',
            'severity' => 'high',
            'status' => 'published',
            'created_by' => $mao->id,
            'posted_by' => $mao->id,
        ]);
        $this->actingAs($fKap)->from(route('planting-advisories.index'))->post(route('planting-advisories.feedback', $adv), [
            'is_helpful' => '1',
            'comment' => str_repeat('F', 2001),
        ])->assertSessionHasErrors('comment');
    }

    public function test_TC_AFB_004(): void
    {
        $mao = $this->mao();
        $fKap = $this->farmer('Kapito');
        $adv = Advisory::create([
            'title' => 'Kapito Adv',
            'content' => 'Body.',
            'type' => 'General',
            'severity' => 'high',
            'status' => 'published',
            'created_by' => $mao->id,
            'posted_by' => $mao->id,
        ]);
        $this->actingAs($fKap)->post(route('planting-advisories.feedback', $adv), [
            'is_helpful' => '1',
            'comment' => 'Need clarification.',
        ])->assertRedirect();
        $fb = AdvisoryFeedback::where('user_id', $fKap->id)->firstOrFail();

        $this->actingAs($mao)->post(route('advisory-feedback.respond', $fb), [
            'mao_response' => 'We will inspect your barangay.',
        ])->assertRedirect();
        $this->assertNotNull($fb->fresh()->mao_response);
    }

    public function test_TC_AFB_005(): void
    {
        $mao = $this->mao();
        $fKap = $this->farmer('Kapito');
        $adv = Advisory::create([
            'title' => 'Kapito Adv',
            'content' => 'Body.',
            'type' => 'General',
            'severity' => 'high',
            'status' => 'published',
            'created_by' => $mao->id,
            'posted_by' => $mao->id,
        ]);
        $this->actingAs($fKap)->post(route('planting-advisories.feedback', $adv), [
            'is_helpful' => '1',
            'comment' => 'Need clarification.',
        ])->assertRedirect();
        $fb = AdvisoryFeedback::where('user_id', $fKap->id)->firstOrFail();

        $this->actingAs($mao)->from(route('management.advisories.index'))->post(route('advisory-feedback.respond', $fb), [
            'mao_response' => '',
        ])->assertSessionHasErrors('mao_response');
    }
}
