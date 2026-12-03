<?php

namespace Tests\Feature\TestCaseDoc;

use App\Models\Farm;
use App\Models\FarmerOrganization;
use App\Models\User;
use Database\Seeders\FarmerOrganizationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Section12AssociationsTest extends TestCase
{
    use RefreshDatabase;

    private function setupData(): array
    {
        $this->seed(FarmerOrganizationSeeder::class);
        $org = FarmerOrganization::query()->where('barangay', 'Balibago')->firstOrFail();
        $mao = User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE, 'barangay' => 'Balibago', 'privacy_agreed_at' => now()]);
        $farmer = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'barangay' => 'Balibago', 'privacy_agreed_at' => now()]);

        return [$org, $mao, $farmer];
    }

    private function pendingFarm(User $farmer, string $otherName = 'New Balibago Farmers Assoc'): Farm
    {
        $farm = new Farm([
            'user_id' => $farmer->id,
            'farm_name' => 'Assoc Farm ' . uniqid(),
            'barangay' => 'Balibago',
            'farm_type' => 'Irrigated',
            'farm_size_hectares' => 2.0,
        ]);
        $farm->forceFill([
            'association_status' => Farm::ASSOCIATION_PENDING,
            'association_other_name' => $otherName,
        ])->save();

        return $farm;
    }

    public function test_TC_FAL_001(): void
    {
        [$org, $mao, $farmer] = $this->setupData();
        $farm = $this->pendingFarm($farmer);
        $this->actingAs($mao)->post(route('mao.farm-associations.link', $farm), [
            'farmer_organization_id' => $org->id,
        ])->assertRedirect();
        $this->assertSame($org->id, $farm->fresh()->farmer_organization_id);
    }

    public function test_TC_FAL_002(): void
    {
        [, $mao, $farmer] = $this->setupData();
        $farm = $this->pendingFarm($farmer, 'Balibago Rice Growers 2026');
        $this->actingAs($mao)->post(route('mao.farm-associations.store', $farm), [
            'name' => 'Balibago Rice Growers 2026',
            'barangay' => 'Balibago',
            'farm_type' => 'Rainfed',
        ])->assertRedirect();
        $this->assertDatabaseHas('farmer_organizations', ['name' => 'Balibago Rice Growers 2026']);
    }

    public function test_TC_FAL_003(): void
    {
        [$org, $mao, $farmer] = $this->setupData();
        $farm = $this->pendingFarm($farmer);
        $this->actingAs($mao)->from(route('mao.farm-associations.index'))->post(route('mao.farm-associations.store', $farm), [
            'name' => $org->name,
            'barangay' => 'Balibago',
            'farm_type' => 'Rainfed',
        ])->assertSessionHasErrors();
    }

    public function test_TC_FAL_004(): void
    {
        [, $mao, $farmer] = $this->setupData();
        $farm = $this->pendingFarm($farmer);
        $this->actingAs($mao)->from(route('mao.farm-associations.index'))->post(route('mao.farm-associations.store', $farm), [
            'name' => 'Unique Org',
            'barangay' => 'Cumba',
            'farm_type' => 'Rainfed',
        ])->assertSessionHasErrors();
    }

    public function test_TC_FAL_005(): void
    {
        [, $mao, $farmer] = $this->setupData();
        $farm = $this->pendingFarm($farmer, 'Unknown Group');
        $this->actingAs($mao)->post(route('mao.farm-associations.reject', $farm), [
            'note' => 'Organization not registered in Balibago.',
        ])->assertRedirect();
        $this->assertSame(Farm::ASSOCIATION_NOT_MEMBER, $farm->fresh()->association_status);
    }

    public function test_TC_FAL_006(): void
    {
        [, $mao, $farmer] = $this->setupData();
        $farm = $this->pendingFarm($farmer);
        $this->actingAs($mao)->post(route('mao.farm-associations.undeclared.update'), [
            'farm_ids' => [$farm->id],
        ])->assertRedirect();
    }

    public function test_TC_FAL_007(): void
    {
        [, $mao] = $this->setupData();
        $this->actingAs($mao)->from(route('mao.farm-associations.undeclared'))->post(route('mao.farm-associations.undeclared.update'), [
            'farm_ids' => [],
        ])->assertSessionHasErrors();
    }

    public function test_TC_FAL_008(): void
    {
        [$org, $mao] = $this->setupData();
        $this->actingAs($mao)->post(route('mao.associations.farm-types.update', $org), ['farm_type' => 'Irrigated'])->assertRedirect();
        $this->assertSame('Irrigated', $org->fresh()->farm_type);
    }

    public function test_TC_FAL_009(): void
    {
        [, $mao] = $this->setupData();
        $this->actingAs($mao)->post(route('mao.associations.yield-override.store'), [
            'rainfed_diff_pct' => -10,
            'note' => 'Dry season adjustment',
        ])->assertRedirect();
    }

    public function test_TC_FAL_010(): void
    {
        [, $mao] = $this->setupData();
        $this->actingAs($mao)->from(route('mao.associations.farm-types.index'))->post(route('mao.associations.yield-override.store'), [
            'rainfed_diff_pct' => -31,
            'note' => 'Out of range',
        ])->assertSessionHasErrors();
    }

    public function test_TC_FAL_011(): void
    {
        [, $mao] = $this->setupData();
        $this->actingAs($mao)->delete(route('mao.associations.yield-override.destroy'))->assertRedirect();
    }
}
