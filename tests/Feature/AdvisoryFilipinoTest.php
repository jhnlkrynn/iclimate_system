<?php

namespace Tests\Feature;

use App\Jobs\TranslateAdvisoryToFilipino;
use App\Models\PlantingAdvisory;
use App\Models\User;
use App\Services\Advisories\AdvisoryTranslation;
use App\Support\FarmerAdvisoryView;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** 2026-12-12 (owner request): with Filipino chosen, every advisory reads in Filipino, PAGASA bulletins included. */
class AdvisoryFilipinoTest extends TestCase
{
    use RefreshDatabase;

    private const PAGASA_SUMMARY = 'A low pressure area east of Mindanao may bring rains of 50 to 100 mm to Batangas on December 14.';

    private const PAGASA_FIL = 'Ang low pressure area sa silangan ng Mindanao ay maaaring magdala ng ulan na 50 hanggang 100 mm sa Batangas sa Disyembre 14.';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.groq.enabled' => true, 'services.groq.key' => 'test-key']);
    }

    public function test_iclimate_rule_sentences_have_exact_filipino_without_any_outside_service(): void
    {
        Http::fake();
        $advisory = $this->advisory([
            'title' => 'Supplemental Irrigation May Be Needed',
            'summary' => '7-Day outlook: Low forecast rainfall and expected water loss may reduce field moisture.',
        ]);

        $this->assertSame('Pananaw (7 Araw): Maaaring matuyo ang bukid dahil kaunti ang inaasahang ulan at mabilis mawala ang tubig.', $advisory->localSummary('fil'));
        $this->assertNotSame($advisory->title, $advisory->localTitle('fil'));
        $this->assertSame($advisory->displaySummary(), $advisory->localSummary('en'));
        Http::assertNothingSent();
    }

    public function test_a_pagasa_bulletin_is_translated_once_and_shown_in_filipino(): void
    {
        Queue::fake();
        Http::fake(['*' => Http::response($this->aiReply(['title' => 'Babala sa Malakas na Ulan', 'summary' => self::PAGASA_FIL, 'message' => self::PAGASA_FIL]))]);
        $advisory = $this->advisory(['title' => 'Rainfall Warning', 'summary' => self::PAGASA_SUMMARY, 'message' => self::PAGASA_SUMMARY]);

        Queue::assertPushed(TranslateAdvisoryToFilipino::class, fn ($job) => $job->advisoryId === $advisory->id);
        $this->assertSame(self::PAGASA_SUMMARY, $advisory->localSummary('fil'), 'English until the translation is ready');

        $this->assertTrue(app(AdvisoryTranslation::class)->translateAndStore($advisory));
        $advisory->refresh();
        $this->assertSame(self::PAGASA_FIL, $advisory->localSummary('fil'));
        $this->assertSame('Babala sa Malakas na Ulan', $advisory->localTitle('fil'));
        $this->assertSame(self::PAGASA_SUMMARY, $advisory->localSummary('en'));
        $this->assertTrue(AdvisoryTranslation::isTranslatedFromEnglish($advisory));
        $this->assertFalse(AdvisoryTranslation::needsTranslation($advisory));
    }

    public function test_a_translation_that_changes_a_number_is_never_shown(): void
    {
        Queue::fake();
        $wrong = str_replace('100', '10', self::PAGASA_FIL);
        Http::fake(['*' => Http::response($this->aiReply(['title' => 'Babala', 'summary' => $wrong, 'message' => $wrong]))]);
        $advisory = $this->advisory(['title' => 'Rainfall Warning', 'summary' => self::PAGASA_SUMMARY, 'message' => self::PAGASA_SUMMARY]);

        $this->assertFalse(app(AdvisoryTranslation::class)->translateAndStore($advisory));
        $this->assertSame(self::PAGASA_SUMMARY, $advisory->fresh()->localSummary('fil'));
    }

    public function test_an_edited_advisory_is_not_shown_with_its_old_translation(): void
    {
        Queue::fake();
        Http::fake(['*' => Http::response($this->aiReply(['title' => 'Babala', 'summary' => self::PAGASA_FIL, 'message' => self::PAGASA_FIL]))]);
        $advisory = $this->advisory(['title' => 'Rainfall Warning', 'summary' => self::PAGASA_SUMMARY, 'message' => self::PAGASA_SUMMARY]);
        app(AdvisoryTranslation::class)->translateAndStore($advisory);

        $advisory->refresh()->update(['summary' => 'Rains of 100 to 200 mm are now expected in Batangas.']);

        $this->assertSame('Rains of 100 to 200 mm are now expected in Batangas.', $advisory->fresh()->localSummary('fil'));
        $this->assertTrue(AdvisoryTranslation::needsTranslation($advisory->fresh()));
    }

    public function test_text_already_in_filipino_is_left_as_written(): void
    {
        Queue::fake();
        $advisory = $this->advisory([
            'source' => 'MAO Alert',
            'title' => 'Paalala sa mga magsasaka',
            'summary' => 'Huwag munang magtanim ngayong linggo dahil sa inaasahang ulan.',
            'message' => 'Ihanda ang mga kanal sa inyong bukid para hindi bahain ang palay.',
        ]);

        $this->assertFalse(AdvisoryTranslation::needsTranslation($advisory));
        $this->assertSame($advisory->displaySummary(), $advisory->localSummary('fil'));
    }

    public function test_the_advisory_popup_fixed_words_follow_the_language(): void
    {
        $advisory = $this->advisory(['title' => 'Rainfall Warning', 'summary' => self::PAGASA_SUMMARY, 'severity' => PlantingAdvisory::SEVERITY_HIGH]);
        $fil = new FarmerAdvisoryView($advisory, 'fil');
        $en = new FarmerAdvisoryView($advisory, 'en');

        $this->assertSame('Opisyal na Payo ng PAGASA', $fil->eyebrow());
        $this->assertSame('Official PAGASA Advisory', $en->eyebrow());
        $this->assertSame('Antas ng babala: Mataas', $fil->alertLevel()['label']);
        $this->assertSame('Lahat ng barangay sa Lian', $fil->area());
        $this->assertStringStartsWith('Batay ang payong ito', $fil->importantNote()[0]);
    }

    public function test_a_filipino_farmer_sees_the_pagasa_bulletin_in_filipino_with_the_original_one_tap_away(): void
    {
        Queue::fake();
        Http::fake(['*' => Http::response($this->aiReply(['title' => 'Babala sa Malakas na Ulan', 'summary' => self::PAGASA_FIL, 'message' => self::PAGASA_FIL]))]);
        $advisory = $this->advisory(['title' => 'Rainfall Warning', 'summary' => self::PAGASA_SUMMARY, 'message' => self::PAGASA_SUMMARY]);
        app(AdvisoryTranslation::class)->translateAndStore($advisory);
        $farmer = User::factory()->farmer()->create(['preferred_language' => 'fil']);

        $this->actingAs($farmer)->get(route('planting-advisories.show', $advisory))
            ->assertOk()
            ->assertSee('Babala sa Malakas na Ulan')
            ->assertSee(self::PAGASA_FIL)
            ->assertSee(__('advisory_view.show_original', [], 'fil'))
            ->assertSee(self::PAGASA_SUMMARY);

        $this->actingAs($farmer)->get(route('planting-advisories.show', $advisory).'?modal=1')
            ->assertOk()
            ->assertSee('Babala sa Malakas na Ulan')
            ->assertSee('Opisyal na Payo ng PAGASA')
            ->assertDontSee('Official PAGASA Advisory');
    }

    private function advisory(array $attributes): PlantingAdvisory
    {
        return PlantingAdvisory::query()->create($attributes + [
            'posted_by' => (User::query()->first() ?? User::factory()->maoPersonnel()->create())->id,
            'source' => PlantingAdvisory::SOURCE_PAGASA_ONLINE_ADVISORY,
            'source_url' => 'https://www.pagasa.dost.gov.ph/regional-forecast/southern-luzon-prsd',
            'advisory_type' => 'weather',
            'type' => 'weather',
            'severity' => PlantingAdvisory::SEVERITY_MODERATE,
            'status' => PlantingAdvisory::STATUS_PUBLISHED,
            'message' => $attributes['summary'] ?? '',
            'content' => $attributes['message'] ?? $attributes['summary'] ?? '',
            'valid_from' => now()->subHour(),
            'valid_until' => now()->addDay(),
        ]);
    }

    private function aiReply(array $fields): array
    {
        return ['choices' => [['message' => ['content' => json_encode($fields, JSON_UNESCAPED_UNICODE)]]]];
    }
}
