<?php

namespace Tests\Feature;

use App\Models\Farm;
use App\Models\FarmerProfile;
use App\Models\RiceVariety;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ClimoraFarmingAssistantTest extends TestCase
{
    use RefreshDatabase;

    private function createFarmerWithFarm(): User
    {
        $user = User::factory()->create([
            'role' => User::ROLE_FARMER,
            'status' => User::STATUS_ACTIVE,
            'barangay' => 'Prenza',
        ]);

        FarmerProfile::query()->create([
            'user_id' => $user->id,
            'full_name' => $user->name,
            'barangay' => 'Prenza',
            'farm_type' => FarmerProfile::FARM_TYPE_IRRIGATED,
            'farm_area' => 2.5,
        ]);

        Farm::query()->create([
            'user_id' => $user->id,
            'farm_name' => 'Farm 1',
            'barangay' => 'Prenza',
            'farm_type' => FarmerProfile::FARM_TYPE_IRRIGATED,
            'area_hectares' => 2.5,
            'is_active' => true,
        ]);

        RiceVariety::query()->create([
            'import_key' => 'nsic-rc-222',
            'variety_name' => 'NSIC Rc 222',
            'variety_type' => 'Inbred',
            'farm_irrigated' => true,
            'farm_rainfed' => false,
            'maturity_tpr_ds' => 114,
            'maturity_tpr_ws' => 114,
            'yield_tpr_ds' => 6.1,
            'yield_tpr_ws' => 5.7,
            'is_active' => true,
        ]);

        RiceVariety::query()->create([
            'import_key' => 'nsic-rc-160',
            'variety_name' => 'NSIC Rc 160',
            'variety_type' => 'Inbred',
            'farm_irrigated' => true,
            'farm_rainfed' => true,
            'maturity_tpr_ds' => 107,
            'maturity_tpr_ws' => 107,
            'yield_tpr_ds' => 5.6,
            'yield_tpr_ws' => 5.2,
            'is_active' => true,
        ]);

        return $user;
    }

    public function test_tagalog_variety_question_passes_db_varieties_to_llm_and_replies_in_tagalog(): void
    {
        $farmer = $this->createFarmerWithFarm();

        Config::set('services.groq.enabled', true);
        Config::set('services.groq.key', 'test-groq-key');
        Config::set('services.groq.base_url', 'https://api.groq.test/openai/v1');

        $capturedContext = '';
        Http::fake([
            'api.groq.test/*' => function (Request $request) use (&$capturedContext) {
                $capturedContext = (string) ($request->data()['messages'][1]['content'] ?? '');

                return Http::response([
                    'choices' => [[
                        'message' => [
                            'content' => "• NSIC Rc 222: 114 araw, mga 114 sako/ha, bagay sa Irrigated.\n• NSIC Rc 160: 107 araw, mga 104 sako/ha, matibay sa bukid mo.\n\nAng dapat gawin: Pumili ng sertipikadong binhi sa MAO.",
                        ],
                    ]],
                ]);
            },
        ]);

        $response = $this->actingAs($farmer)->postJson(route('ai-chat.message'), [
            'question' => 'Anong magandang variety ng palay para sa bukid ko?',
            'save_conversation' => false,
        ]);

        $response->assertOk();
        $answer = (string) $response->json('chat.answer');

        $this->assertStringContainsString('NSIC Rc 222', $capturedContext);
        $this->assertStringContainsString('NSIC Rc 160', $capturedContext);
        $this->assertStringContainsString('Prenza', $capturedContext);
        $this->assertStringContainsString('NSIC Rc 222', $answer);
        $this->assertStringContainsString('araw', $answer);
        $this->assertStringContainsString('sako/ha', $answer);
    }

    public function test_pest_question_never_returns_exact_chemical_doses(): void
    {
        $farmer = $this->createFarmerWithFarm();

        Config::set('services.groq.enabled', true);
        Config::set('services.groq.key', 'test-groq-key');
        Config::set('services.groq.base_url', 'https://api.groq.test/openai/v1');

        Http::fake([
            'api.groq.test/*' => Http::response([
                'choices' => [[
                    'message' => [
                        'content' => "• Spray 25 mL/L of insecticide if needed.\n• Keep bunds clean of weeds.",
                    ],
                ]],
            ]),
        ]);

        $response = $this->actingAs($farmer)->postJson(route('ai-chat.message'), [
            'question' => 'What should I do about rice pests in my field?',
            'save_conversation' => false,
        ]);

        $response->assertOk();
        $answer = (string) $response->json('chat.answer');

        $this->assertStringNotContainsString('25 mL/L', $answer);
        $this->assertStringContainsString('Ask your MAO technician for the right product and amount.', $answer);
    }

    public function test_off_topic_question_is_politely_declined(): void
    {
        $farmer = $this->createFarmerWithFarm();
        Config::set('services.groq.enabled', false);

        $response = $this->actingAs($farmer)->postJson(route('ai-chat.message'), [
            'question' => 'Who won the NBA finals yesterday?',
            'save_conversation' => false,
        ]);

        $response->assertOk();
        $answer = (string) $response->json('chat.answer');

        $this->assertStringContainsString('rice farming and iClimate', $answer);
    }

    public function test_uat_farmer_etan_variety_question_with_filipino_and_auto_language_returns_db_varieties_never_planting_template_or_generic_error(): void
    {
        $farmer = $this->createFarmerWithFarm();
        $farmer->forceFill(['email' => 'uat-farmer@example.com'])->save();

        // Add 8 more varieties (10 total) to verify max-8 pre-filtering for Groq context.
        for ($i = 1; $i <= 8; $i++) {
            RiceVariety::query()->create([
                'import_key' => "nsic-rc-extra-{$i}",
                'variety_name' => "NSIC Rc Extra {$i}",
                'variety_type' => 'Inbred',
                'farm_irrigated' => true,
                'farm_rainfed' => true,
                'maturity_tpr_ds' => 112,
                'maturity_tpr_ws' => 112,
                'yield_tpr_ds' => 5.0 + ($i * 0.05),
                'yield_tpr_ws' => 4.8 + ($i * 0.05),
                'is_active' => true,
            ]);
        }

        // 1) Chat language = Filipino (tl), Groq succeeds
        $this->actingAs($farmer)->patchJson(route('ai-chat.language'), ['language' => 'tl'])->assertOk();
        Config::set('services.groq.enabled', true);
        Config::set('services.groq.key', 'test-groq-key');
        Config::set('services.groq.base_url', 'https://api.groq.test/openai/v1');

        $capturedUserPrompt = '';
        Http::fake([
            'api.groq.test/*' => function (Request $request) use (&$capturedUserPrompt) {
                $capturedUserPrompt = (string) ($request->data()['messages'][1]['content'] ?? '');

                return Http::response([
                    'choices' => [[
                        'message' => [
                            'content' => "• NSIC Rc 222: 114 araw, mga 114 sako/ha, bagay sa Irrigated.\n• NSIC Rc 160: 107 araw, mga 104 sako/ha.\n\nAng dapat gawin: Pumili ng binhi mula sa MAO.",
                        ],
                    ]],
                ]);
            },
        ]);

        $resFil = $this->actingAs($farmer)->postJson(route('ai-chat.message'), [
            'question' => 'ano magandang itanim na variety sa farm ko',
            'save_conversation' => false,
        ]);

        $resFil->assertOk();
        $this->assertNotSame('planting_recommendation', $resFil->json('chat.intent'));
        $this->assertNotSame('Planting Recommendation', $resFil->json('chat.intent'));
        $this->assertStringNotContainsString('Hindi makasagot ang assistant ngayon', (string) $resFil->json('chat.answer'));
        $this->assertStringContainsString('NSIC Rc 222', (string) $resFil->json('chat.answer'));
        $this->assertLessThanOrEqual(8, substr_count($capturedUserPrompt, '"fits_user_farm"'));

        // 2) Chat language = Auto (null), Groq fails -> must fall back to real DB varieties, never generic error
        $farmer->forceFill(['ai_language' => null])->save();
        Http::fake([
            'api.groq.test/*' => Http::response(['error' => 'upstream timeout'], 503),
        ]);

        $resAuto = $this->actingAs($farmer)->postJson(route('ai-chat.message'), [
            'question' => 'ano magandang itanim na variety sa farm ko',
            'save_conversation' => false,
        ]);

        $resAuto->assertOk();
        $autoAnswer = (string) $resAuto->json('chat.answer');
        $this->assertNotSame('planting_recommendation', $resAuto->json('chat.intent'));
        $this->assertStringNotContainsString('Hindi makasagot ang assistant ngayon', $autoAnswer);
        $this->assertStringContainsString('NSIC Rc', $autoAnswer);
    }
}
