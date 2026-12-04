<?php

namespace Tests\Feature;

use App\Models\RiceProduction;
use App\Models\User;
use App\Support\LianBarangays;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** SQA 2026-12-04 (TC-BRG-002): the rice production form offers Lian's 19 barangays; old names stay on their rows. */
class RiceProductionBarangayListTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['*' => Http::response([], 500)]);
    }

    private function mao(): User
    {
        return User::factory()->create(['role' => User::ROLE_MAO, 'status' => User::STATUS_ACTIVE]);
    }

    public function test_the_form_lists_the_nineteen_official_barangays_only(): void
    {
        $html = $this->actingAs($this->mao())->get(route('rice-productions.create'))->assertOk()->getContent();
        foreach (LianBarangays::all() as $name) {
            $this->assertStringContainsString('<option value="'.e($name).'"', $html);
        }
        $this->assertCount(19, LianBarangays::all());
        $this->assertStringNotContainsString('TAN-AG SAN DIEGO', $html);
    }

    public function test_a_record_saved_under_an_old_name_keeps_it_when_edited_and_new_records_need_an_official_name(): void
    {
        $mao = $this->mao();
        $old = RiceProduction::query()->forceCreate(['barangay' => 'TAN-AG SAN DIEGO', 'season' => 'Wet', 'year' => 2025, 'yield_per_hectare' => 3.08, 'area_hectares' => 59.4]);

        $this->actingAs($mao)->get(route('rice-productions.edit', $old))->assertOk()->assertSee('TAN-AG SAN DIEGO (old name)');
        $this->actingAs($mao)->put(route('rice-productions.update', $old), ['barangay' => 'TAN-AG SAN DIEGO', 'season' => 'Wet', 'year' => 2025, 'yield_per_hectare' => 3.10, 'area_hectares' => 59.4, 'production_month' => '2025-09'])->assertSessionHasNoErrors();
        $this->assertSame('TAN-AG SAN DIEGO', $old->fresh()->barangay);

        $this->actingAs($mao)->post(route('rice-productions.store'), ['barangay' => 'TAN-AG SAN DIEGO', 'season' => 'Wet', 'year' => 2025, 'production_month' => '2025-09'])->assertSessionHasErrors('barangay');
    }
}
