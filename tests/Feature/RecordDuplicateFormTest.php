<?php

namespace Tests\Feature;

use App\Models\ClimateRecord;
use App\Models\RiceProduction;
use App\Models\User;
use App\Support\RecordDuplicates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * SQA 2026-12-04 (exploratory, Add forms of TC-REC-001 / TC-REC-008): a second record with the same key is refused with
 * a clear message, using the CSV import's duplicate rule. It used to end in the database's duplicate-key error (500).
 */
class RecordDuplicateFormTest extends TestCase
{
    use RefreshDatabase;

    private function maoHead(): User
    {
        return User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE, 'is_mao_head' => true]);
    }

    private function climate(array $overrides = []): array
    {
        return ['record_date' => '2025-06-01', 'rainfall' => 12.5, 'temperature' => 28, 'humidity' => 80, 'wind_speed' => 3, 'season' => 'Wet', 'source' => 'PAGASA', ...$overrides];
    }

    private function rice(array $overrides = []): array
    {
        return ['year' => 2025, 'season' => 'Wet', 'barangay' => 'Balibago', 'irrigation_type' => 'Irrigated', 'production_month' => '2025-10',
            'area_hectares' => 10, 'total_production' => 45, 'yield_per_hectare' => 4.5, ...$overrides];
    }

    public function test_a_second_climate_record_for_the_same_date_is_refused_with_a_clear_message(): void
    {
        $mao = $this->maoHead();
        $this->actingAs($mao)->post(route('climate-records.store'), $this->climate())->assertRedirect();

        // Another source on the same date is still the same record (one climate record per date).
        $this->actingAs($mao)->from(route('climate-records.create'))->post(route('climate-records.store'), $this->climate(['source' => 'Another station']))
            ->assertRedirect(route('climate-records.create'))
            ->assertSessionHasErrors(['record_date' => RecordDuplicates::MESSAGES['climate-records']]);

        $this->assertSame(1, ClimateRecord::query()->count());
    }

    public function test_editing_a_climate_record_keeps_its_own_date_but_cannot_take_another_records_date(): void
    {
        $mao = $this->maoHead();
        $first = ClimateRecord::query()->create($this->climate());
        $second = ClimateRecord::query()->create($this->climate(['record_date' => '2025-07-01']));

        $this->actingAs($mao)->put(route('climate-records.update', $first), $this->climate(['rainfall' => 20]))->assertSessionHasNoErrors();
        $this->assertEquals(20, (float) $first->fresh()->rainfall);

        $this->actingAs($mao)->put(route('climate-records.update', $second), $this->climate())
            ->assertSessionHasErrors(['record_date' => RecordDuplicates::MESSAGES['climate-records']]);
        $this->assertSame('2025-07-01', $second->fresh()->record_date->toDateString());
    }

    public function test_a_second_rice_production_record_with_the_same_key_is_refused_with_a_clear_message(): void
    {
        $mao = $this->maoHead();
        $this->actingAs($mao)->post(route('rice-productions.store'), $this->rice())->assertRedirect()->assertSessionHasNoErrors();

        // A different harvest month is the same record: barangay, season, year and irrigation type are the key.
        $this->actingAs($mao)->from(route('rice-productions.create'))->post(route('rice-productions.store'), $this->rice(['production_month' => '2025-11']))
            ->assertRedirect(route('rice-productions.create'))
            ->assertSessionHasErrors(['barangay' => RecordDuplicates::MESSAGES['rice-productions']]);
        $this->assertSame(1, RiceProduction::query()->count());

        // Another irrigation type is a different record.
        $this->actingAs($mao)->post(route('rice-productions.store'), $this->rice(['irrigation_type' => 'Rainfed']))->assertSessionHasNoErrors();
        $this->assertSame(2, RiceProduction::query()->count());
    }
}
