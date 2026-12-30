<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MaoRemovedAnalysisPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_restored_mao_analysis_pages_are_accessible_including_harvest_training(): void
    {
        $mao = User::factory()->create([
            'role' => User::ROLE_MAO,
            'status' => User::STATUS_ACTIVE,
            'position' => 'Municipal Agriculturist',
        ]);

        foreach ([
            '/analysis/impact',
            '/analysis/forecast',
            '/analysis/model-evaluation',
            // SQA 2026-12-05 (TC-RPT-020): Harvest Training and its CSV export are back.
            '/analysis/harvest-training',
            '/analysis/harvest-training/export',
        ] as $url) {
            $this->actingAs($mao)->get($url)->assertOk();
        }

        $forecastHtml = $this->actingAs($mao)->get(route('weather-predictions.index'))->assertOk()->getContent();
        $this->assertStringContainsString('/analysis/impact', $forecastHtml);
        $this->assertStringContainsString('/analysis/forecast', $forecastHtml);
        $this->assertStringNotContainsString('/analysis/model-evaluation', $forecastHtml, 'its tab was removed 2026-12-30; the page itself still opens');
        $this->assertStringContainsString('/analysis/harvest-training', $forecastHtml, 'its tab is back with the other analysis pages');
    }
}
