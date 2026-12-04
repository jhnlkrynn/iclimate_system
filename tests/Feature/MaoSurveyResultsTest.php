<?php

namespace Tests\Feature;

use App\Models\FarmerSurveyResponse;
use App\Models\MaoUserBarangay;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** SQA 2026-12-04 (TC-SRV-009): MAO Staff see farmers' survey averages and comments per subject. */
class MaoSurveyResultsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['*' => Http::response([], 500)]);
    }

    private function answer(string $subject, string $barangay, int $score, ?string $comment = null): void
    {
        $farmer = User::factory()->farmer()->create(['barangay' => $barangay, 'status' => User::STATUS_ACTIVE]);
        FarmerSurveyResponse::query()->create([
            'user_id' => $farmer->id, 'subject' => $subject, 'category' => FarmerSurveyResponse::SUBJECT_CATEGORY[$subject],
            'barangay' => $barangay, 'useful' => $score, 'accurate' => $score, 'helpful' => $score, 'comment' => $comment,
            'answered_on' => now()->toDateString(),
        ]);
    }

    public function test_mao_sees_averages_and_comments_per_subject(): void
    {
        $this->answer('advisory', 'Prenza', 5, 'QA-Very clear advice');
        $this->answer('advisory', 'Kapito', 3);
        $this->answer('weather', 'Kapito', 2, 'QA-Rain came a day late');
        $mao = User::factory()->create(['role' => User::ROLE_MAO, 'status' => User::STATUS_ACTIVE]);

        $this->actingAs($mao)->get(route('reports.index'))->assertOk()->assertSee(route('mao.survey-results.index'), false);
        $this->actingAs($mao)->get(route('mao.survey-results.index'))->assertOk()
            ->assertSee('Farmer Survey Results')
            ->assertSee('The farming advisories')
            ->assertSee('4.0 / 5')
            ->assertSee('2.0 / 5')
            ->assertSee('QA-Very clear advice')
            ->assertSee('QA-Rain came a day late');
    }

    public function test_assigned_staff_see_only_their_barangays_and_farmers_cannot_open_it(): void
    {
        $this->answer('advisory', 'Prenza', 5, 'QA-From Prenza');
        $this->answer('advisory', 'Kapito', 1, 'QA-From Kapito');
        $tech = User::factory()->create(['role' => User::ROLE_MAO, 'status' => User::STATUS_ACTIVE]);
        MaoUserBarangay::create(['user_id' => $tech->id, 'barangay' => 'Kapito']);

        $this->actingAs($tech)->get(route('mao.survey-results.index'))->assertOk()->assertSee('QA-From Kapito')->assertDontSee('QA-From Prenza');

        $farmer = User::factory()->farmer()->create(['status' => User::STATUS_ACTIVE, 'privacy_agreed_at' => now()]);
        $this->assertNotSame(200, $this->actingAs($farmer)->get('/mao/survey-results')->getStatusCode());
    }
}
