<?php

namespace Tests\Feature\Sqa20261207;

use App\Models\Conversation;
use App\Models\ConversationMessage;
use App\Models\Farm;
use App\Models\FarmerProfile;
use App\Models\Notification;
use App\Models\User;
use App\Models\YieldPredictionRequest;
use App\Support\NotificationWords;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * TC-LOC-001 (2026-12-07): the English labels a Filipino reader still saw. These are system notifications saved in
 * English, the page links under lists, the Heat Map's level names, sources and counts (from /api/heat-map), the yield
 * page's saved failure reasons, the Messages page's words and the calendar's "+N more". Names, places, variety names and
 * what people typed are left as they are.
 */
class FilipinoLabelsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['*' => Http::response([], 500)]);
    }

    private function farmer(string $language = 'fil'): User
    {
        $farmer = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'barangay' => 'Cumba', 'privacy_agreed_at' => now(), 'preferred_language' => $language]);
        FarmerProfile::create(['user_id' => $farmer->id, 'full_name' => $farmer->name, 'barangay' => 'Cumba', 'farm_type' => 'Irrigated']);

        return $farmer;
    }

    private function as(User $user)
    {
        return $this->actingAs($user)->withCookie('farmer_language', (string) $user->preferred_language);
    }

    public function test_a_system_notification_saved_in_english_reads_in_filipino_with_the_same_names(): void
    {
        $farmer = $this->farmer();
        Notification::query()->create(['user_id' => $farmer->id, 'type' => 'Farm', 'is_read' => false, 'title' => 'Farm needs updates',
            'message' => 'Your farm "Bukid sa Cumba" was rejected. Reason: Area does not match. Fix and resubmit: http://x.test/f/1']);
        Notification::query()->create(['user_id' => $farmer->id, 'type' => 'Announcement', 'is_read' => false, 'title' => 'Seed day', 'message' => 'Typed by the MAO.']);

        $this->as($farmer)->get('/notifications')->assertOk()
            ->assertSee('Hindi naaprubahan ang iyong bukid')
            ->assertSee('Hindi naaprubahan ang iyong bukid na &quot;Bukid sa Cumba&quot;. Dahilan: Area does not match. Ayusin at ipasa muli: http://x.test/f/1', false)
            ->assertDontSee('Farm needs updates')
            ->assertSee('Typed by the MAO.');   // what a person wrote is never changed

        // the saved text itself is unchanged, and an English reader gets English back from Filipino text
        $this->assertDatabaseHas('notifications', ['user_id' => $farmer->id, 'title' => 'Farm needs updates']);
        $this->assertSame('Farm approved', NotificationWords::forReader('Aprubado na ang iyong bukid', 'en'));
        $this->assertNull(NotificationWords::localeFor(User::factory()->maoPersonnel()->create()));
    }

    public function test_page_links_under_a_list_are_in_filipino(): void
    {
        $this->assertSame('Susunod &raquo;', trans('pagination.next', [], 'fil'));
        $this->assertSame('&laquo; Nakaraan', trans('pagination.previous', [], 'fil'));
        foreach (['Showing', 'to', 'of', 'results', '+:count more', 'Show fewer'] as $key) {
            $this->assertNotSame($key, __($key, [], 'fil'), $key);
        }
    }

    public function test_heat_map_data_names_levels_and_sources_in_the_farmers_language(): void
    {
        $farmer = $this->farmer();
        foreach (['flood', 'drought', 'yield', 'weather_risk'] as $layer) {
            $json = $this->as($farmer)->getJson('/api/heat-map?layer='.$layer.'&period=week')->assertOk()->json();
            $labels = collect($json['barangays'])->pluck('label')->unique()->values()->all();
            $this->assertNotContains('Unavailable', $labels, $layer);
            $this->assertNotContains('No estimate yet', $labels, $layer);
            $this->assertStringNotContainsString('Stored Open-Meteo', (string) $json['source'], $layer);
            $this->assertNotSame('iClimate forecast', $json['source'], $layer);
        }

        // MAO staff (and an English farmer) still get English
        $mao = User::factory()->maoPersonnel()->create(['status' => User::STATUS_APPROVED]);
        $this->assertContains('Unavailable', collect($this->actingAs($mao)->getJson('/api/heat-map?layer=flood&period=week')->json('barangays'))->pluck('label')->all());
        $this->assertNotSame(
            $this->as($farmer)->getJson('/api/heat-map?layer=yield&period=week')->json('source'),
            $this->as($this->farmer('en'))->getJson('/api/heat-map?layer=yield&period=week')->json('source'),
        );

        $page = $this->as($farmer)->get('/heat-map')->assertOk()->getContent();
        $this->assertStringContainsString('Palakihin', $page);   // zoom button title handed to heat-map.js
        $this->assertStringContainsString('barangay', $page);
    }

    public function test_a_saved_yield_failure_reason_reads_in_filipino(): void
    {
        $farmer = $this->farmer();
        $farm = Farm::create(['user_id' => $farmer->id, 'farm_name' => 'Bukid', 'barangay' => 'Cumba', 'farm_type' => 'Irrigated', 'farm_size_hectares' => 1.5,
            'farm_size_method' => Farm::SIZE_EXACT, 'is_primary' => true, 'verification_status' => Farm::VERIFICATION_APPROVED]);
        YieldPredictionRequest::create(['user_id' => $farmer->id, 'farm_id' => $farm->id, 'scope' => 'farm', 'barangay' => 'Cumba', 'season' => 'Dry',
            'farm_type' => 'Irrigated', 'area_hectares' => 1.5, 'target_month' => '2027-03-01', 'status' => YieldPredictionRequest::FAILED,
            'error' => 'The rice-yield model could not be reached. Please try again later.', 'completed_at' => now()]);

        $this->as($farmer)->get('/analysis/yield')->assertOk()
            ->assertSee('Hindi maabot ang modelo ng ani ng palay. Subukan muli mamaya.')
            ->assertDontSee('The rice-yield model could not be reached.');
    }

    public function test_messages_page_words_are_in_filipino(): void
    {
        $farmer = $this->farmer();
        $mao = User::factory()->maoPersonnel()->create(['status' => User::STATUS_APPROVED, 'name' => 'Staff Uno']);
        $conversation = Conversation::query()->create(['participant_one_id' => $farmer->id, 'participant_two_id' => $mao->id, 'last_message_at' => now()]);
        ConversationMessage::query()->create(['conversation_id' => $conversation->id, 'sender_id' => $farmer->id, 'body' => null,
            'attachment_path' => 'x/photo.jpg', 'attachment_name' => 'photo.jpg', 'attachment_mime' => 'image/jpeg']);

        $html = $this->as($farmer)->get('/messages')->assertOk()->getContent();

        $this->assertStringContainsString('Ikaw: Kalakip: photo.jpg', $html);
        $this->assertStringContainsString('Kawani ng MAO', $html);
        $this->assertStringNotContainsString("'Online' : 'Offline'", $html);
        $this->assertStringNotContainsString('You: ', $html);
    }

    public function test_calendar_plan_line_more_link_and_automatic_advisory_titles_are_in_filipino(): void
    {
        $farmer = $this->farmer();
        $farm = Farm::create(['user_id' => $farmer->id, 'farm_name' => 'Bukid', 'barangay' => 'Cumba', 'farm_type' => 'Irrigated', 'farm_size_hectares' => 1.5,
            'farm_size_method' => Farm::SIZE_EXACT, 'is_primary' => true, 'verification_status' => Farm::VERIFICATION_APPROVED]);
        \App\Models\FarmerPlantingSchedule::create(['user_id' => $farmer->id, 'farm_id' => $farm->id, 'barangay' => 'Cumba', 'rice_variety' => 'NSIC Rc 222',
            'season' => 'Wet', 'farm_type' => 'Irrigated', 'farm_area_hectares' => 1.5, 'planting_date' => now()->toDateString(), 'status' => 'Planted']);

        $this->as($farmer)->get('/calendar')->assertOk()
            ->assertSee('Cumba · Tag-ulan (May–Okt), Patubig')
            ->assertDontSee('Wet season, Irrigated');

        $this->assertSame('Maaaring Kailangan ng Dagdag na Patubig (24 Oras)', \App\Support\FarmerAdvisoryView::localizeTitle('24-Hour Supplemental Irrigation May Be Needed', 'fil'));
        $this->assertSame('24-Hour Supplemental Irrigation May Be Needed', \App\Support\FarmerAdvisoryView::localizeTitle('24-Hour Supplemental Irrigation May Be Needed', 'en'));
        $this->assertSame('PAGASA Weekly Weather Outlook', \App\Support\FarmerAdvisoryView::localizeTitle('PAGASA Weekly Weather Outlook', 'fil'));   // an official title stays
        $this->assertSame('+3 pa', __('+:count more', ['count' => 3], 'fil'));
    }

    public function test_new_words_exist_in_english_and_filipino(): void
    {
        foreach (['messages', 'yield_request', 'farmer'] as $file) {
            $en = array_keys(\Illuminate\Support\Arr::dot(require lang_path("en/{$file}.php")));
            $fil = array_keys(\Illuminate\Support\Arr::dot(require lang_path("fil/{$file}.php")));
            $this->assertSame([], array_values(array_diff($en, $fil)), "{$file}: missing in fil");
            $this->assertSame([], array_values(array_diff($fil, $en)), "{$file}: missing in en");
        }
    }
}
