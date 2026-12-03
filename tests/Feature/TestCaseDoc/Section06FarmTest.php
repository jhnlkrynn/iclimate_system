<?php

namespace Tests\Feature\TestCaseDoc;

use App\Models\Farm;
use App\Models\FarmerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Section06FarmTest extends TestCase
{
    use RefreshDatabase;

    private function farmer(): User
    {
        $u = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'barangay' => 'Balibago', 'privacy_agreed_at' => now()]);
        FarmerProfile::create(['user_id' => $u->id, 'full_name' => $u->name, 'barangay' => 'Balibago']);

        return $u;
    }

    private function baseFarm(): array
    {
        return [
            'farm_name' => 'North Field',
            'barangay' => 'Balibago',
            'farm_type' => 'Rainfed',
            'farm_size_value' => '2',
            'farm_size_unit' => 'hectares',
            'association_status' => Farm::ASSOCIATION_NOT_MEMBER,
        ];
    }

    private function pt(float $lat, float $lng): array
    {
        return ['lat' => $lat, 'lng' => $lng];
    }

    public function test_TC_FRM_001(): void
    {
        $f = $this->farmer();
        $this->actingAs($f)->post(route('farmer.farms.store'), $this->baseFarm())->assertRedirect();
        $this->assertDatabaseHas('farms', ['user_id' => $f->id, 'farm_name' => 'North Field']);
    }

    public function test_TC_FRM_002(): void
    {
        $f = $this->farmer();
        $this->actingAs($f)->post(route('farmer.farms.store'), ['farm_name' => 'Small Plot', 'farm_size_value' => '5000', 'farm_size_unit' => Farm::UNIT_SQUARE_METERS] + $this->baseFarm())->assertRedirect();
        $farm = Farm::where('user_id', $f->id)->where('farm_name', 'Small Plot')->firstOrFail();
        $this->assertEquals(0.50, (float) $farm->farm_size_hectares);
    }

    public function test_TC_FRM_003(): void
    {
        $f = $this->farmer();
        $this->actingAs($f)->from(route('farmer.farms.create'))->post(route('farmer.farms.store'), ['barangay' => ''] + $this->baseFarm())->assertSessionHasErrors('barangay');
    }

    public function test_TC_FRM_004(): void
    {
        $f = $this->farmer();
        $this->actingAs($f)->from(route('farmer.farms.create'))->post(route('farmer.farms.store'), ['farm_size_value' => ''] + $this->baseFarm())->assertSessionHasErrors('farm_size_value');
    }

    public function test_TC_FRM_005(): void
    {
        $f = $this->farmer();
        $this->actingAs($f)->from(route('farmer.farms.create'))->post(route('farmer.farms.store'), ['farm_size_value' => '0'] + $this->baseFarm())->assertSessionHasErrors('farm_size_value');
    }

    public function test_TC_FRM_006(): void
    {
        $f = $this->farmer();
        $this->actingAs($f)->from(route('farmer.farms.create'))->post(route('farmer.farms.store'), ['farm_size_unit' => 'acres'] + $this->baseFarm())->assertSessionHasErrors('farm_size_unit');
    }

    public function test_TC_FRM_007(): void
    {
        $f = $this->farmer();
        $this->actingAs($f)->from(route('farmer.farms.create'))->post(route('farmer.farms.store'), ['farm_name' => str_repeat('A', 81)] + $this->baseFarm())->assertSessionHasErrors('farm_name');
    }

    public function test_TC_FRM_008(): void
    {
        $f = $this->farmer();
        $this->actingAs($f)->from(route('farmer.farms.create'))->post(route('farmer.farms.store'), ['location_description' => str_repeat('B', 161)] + $this->baseFarm())->assertSessionHasErrors('location_description');
    }

    public function test_TC_FRM_009(): void
    {
        $f = $this->farmer();
        $this->actingAs($f)->from(route('farmer.farms.create'))->post(route('farmer.farms.store'), ['association_status' => Farm::ASSOCIATION_MEMBER] + $this->baseFarm())->assertSessionHasErrors('farmer_organization_id');
    }

    public function test_TC_FRM_010(): void
    {
        $f = $this->farmer();
        $farm = Farm::create(['user_id' => $f->id, 'farm_name' => 'Edit Field', 'barangay' => 'Balibago', 'farm_type' => 'Rainfed', 'farm_size_hectares' => 2.0]);
        $this->actingAs($f)->put(route('farmer.farms.update', $farm), ['farm_type' => 'Irrigated'] + $this->baseFarm())->assertRedirect();
        $this->assertSame('Irrigated', $farm->fresh()->farm_type);
    }

    public function test_TC_FRM_011(): void
    {
        $f = $this->farmer();
        $other = $this->farmer();
        $otherFarm = Farm::create(['user_id' => $other->id, 'farm_name' => 'Other', 'barangay' => 'Balibago', 'farm_type' => 'Rainfed', 'farm_size_hectares' => 1.0]);
        $r = $this->actingAs($f)->get(route('farmer.farms.edit', $otherFarm));
        $this->assertTrue(in_array($r->getStatusCode(), [403, 404], true));
    }

    public function test_TC_FRM_012(): void
    {
        $f = $this->farmer();
        $farm2 = Farm::create(['user_id' => $f->id, 'farm_name' => 'F2', 'barangay' => 'Balibago', 'farm_type' => 'Rainfed', 'farm_size_hectares' => 1.0]);
        $this->actingAs($f)->post(route('farmer.farms.select'), ['farm_id' => $farm2->id])->assertRedirect();
    }

    public function test_TC_FRM_013(): void
    {
        $f = $this->farmer();
        $f1 = Farm::create(['user_id' => $f->id, 'farm_name' => 'F1', 'barangay' => 'Balibago', 'farm_type' => 'Rainfed', 'farm_size_hectares' => 1.0, 'is_primary' => true]);
        $f2 = Farm::create(['user_id' => $f->id, 'farm_name' => 'F2', 'barangay' => 'Balibago', 'farm_type' => 'Rainfed', 'farm_size_hectares' => 1.0]);
        $this->actingAs($f)->post(route('farmer.farms.primary', $f2))->assertRedirect();
        $this->assertTrue((bool) $f2->fresh()->is_primary);
        $this->assertFalse((bool) $f1->fresh()->is_primary);
    }

    public function test_TC_FRM_014(): void
    {
        $f = $this->farmer();
        $farm = Farm::create(['user_id' => $f->id, 'farm_name' => 'Del', 'barangay' => 'Balibago', 'farm_type' => 'Rainfed', 'farm_size_hectares' => 1.0]);
        $this->actingAs($f)->delete(route('farmer.farms.destroy', $farm))->assertRedirect();
        $this->assertNotNull($farm->fresh()->archived_at);
    }

    public function test_TC_FRM_015(): void
    {
        $f = $this->farmer();
        $farm = Farm::create(['user_id' => $f->id, 'farm_name' => 'Res', 'barangay' => 'Balibago', 'farm_type' => 'Rainfed', 'farm_size_hectares' => 1.0, 'archived_at' => now()]);
        $this->actingAs($f)->post(route('farmer.farms.restore', $farm->id))->assertRedirect();
        $this->assertNull($farm->fresh()->archived_at);
    }

    public function test_TC_FRM_016(): void
    {
        $f = $this->farmer();
        $farm = Farm::create(['user_id' => $f->id, 'farm_name' => 'Exp', 'barangay' => 'Balibago', 'farm_type' => 'Rainfed', 'farm_size_hectares' => 1.0]);
        $this->actingAs($f)->from(route('farmer.my-farm'))->patch(route('farmer.farms.expected-yield', $farm), ['expected_yield_t_ha' => '4.5'])->assertSessionHasNoErrors();
        $this->assertEquals(4.5, (float) $farm->fresh()->expected_yield_t_ha);
    }

    public function test_TC_FRM_017(): void
    {
        $f = $this->farmer();
        $farm = Farm::create(['user_id' => $f->id, 'farm_name' => 'Exp', 'barangay' => 'Balibago', 'farm_type' => 'Rainfed', 'farm_size_hectares' => 1.0]);
        $this->actingAs($f)->from(route('farmer.my-farm'))->patch(route('farmer.farms.expected-yield', $farm), ['expected_yield_t_ha' => '0.05'])->assertSessionHasErrors('expected_yield_t_ha');
    }

    public function test_TC_FRM_018(): void
    {
        $f = $this->farmer();
        $farm = Farm::create(['user_id' => $f->id, 'farm_name' => 'Exp', 'barangay' => 'Balibago', 'farm_type' => 'Rainfed', 'farm_size_hectares' => 1.0]);
        $this->actingAs($f)->from(route('farmer.my-farm'))->patch(route('farmer.farms.expected-yield', $farm), ['expected_yield_t_ha' => '16'])->assertSessionHasErrors('expected_yield_t_ha');
    }

    public function test_TC_FRM_019(): void
    {
        $f = $this->farmer();
        $farm = Farm::create(['user_id' => $f->id, 'farm_name' => 'Exp', 'barangay' => 'Balibago', 'farm_type' => 'Rainfed', 'farm_size_hectares' => 1.0]);
        $this->actingAs($f)->from(route('farmer.my-farm'))->patch(route('farmer.farms.expected-yield', $farm), ['expected_yield_t_ha' => 'abc'])->assertSessionHasErrors('expected_yield_t_ha');
    }

    public function test_TC_MAP_001(): void
    {
        $f = $this->farmer();
        $farm = Farm::create(['user_id' => $f->id, 'farm_name' => 'M1', 'barangay' => 'Balibago', 'farm_type' => 'Rainfed', 'farm_size_hectares' => 1.5]);
        $this->actingAs($f)->putJson(route('farmer.farms.map.update', $farm), ['boundary_coordinates' => [$this->pt(14.0350, 120.6550), $this->pt(14.0350, 120.6565), $this->pt(14.0365, 120.6565), $this->pt(14.0365, 120.6550)]])->assertRedirect();
    }

    public function test_TC_MAP_002(): void
    {
        $f = $this->farmer();
        $farm = Farm::create(['user_id' => $f->id, 'farm_name' => 'M2', 'barangay' => 'Balibago', 'farm_type' => 'Rainfed', 'farm_size_hectares' => 1.5]);
        $this->actingAs($f)->putJson(route('farmer.farms.map.update', $farm), ['boundary_coordinates' => [$this->pt(14.035, 120.655), $this->pt(14.036, 120.656)]])->assertUnprocessable();
    }

    public function test_TC_MAP_003(): void
    {
        $f = $this->farmer();
        $farm = Farm::create(['user_id' => $f->id, 'farm_name' => 'M3', 'barangay' => 'Balibago', 'farm_type' => 'Rainfed', 'farm_size_hectares' => 1.5]);
        $tooMany = array_map(fn ($i) => $this->pt(14.035 + ($i * 0.00001), 120.655), range(0, 100));
        $this->actingAs($f)->putJson(route('farmer.farms.map.update', $farm), ['boundary_coordinates' => $tooMany])->assertUnprocessable();
    }

    public function test_TC_MAP_004(): void
    {
        $f = $this->farmer();
        $farm = Farm::create(['user_id' => $f->id, 'farm_name' => 'M4', 'barangay' => 'Balibago', 'farm_type' => 'Rainfed', 'farm_size_hectares' => 1.5]);
        $this->actingAs($f)->putJson(route('farmer.farms.map.update', $farm), ['boundary_coordinates' => [$this->pt(14.080, 120.620), $this->pt(14.080, 120.622), $this->pt(14.082, 120.622), $this->pt(14.082, 120.620)]])->assertUnprocessable();
    }

    public function test_TC_MAP_005(): void
    {
        $f = $this->farmer();
        $farm = Farm::create(['user_id' => $f->id, 'farm_name' => 'M5', 'barangay' => 'Balibago', 'farm_type' => 'Rainfed', 'farm_size_hectares' => 1.5]);
        $this->actingAs($f)->putJson(route('farmer.farms.map.update', $farm), ['boundary_coordinates' => [$this->pt(14.035, 120.655), $this->pt(14.090, 120.620), $this->pt(14.090, 120.625), $this->pt(14.036, 120.656)]])->assertUnprocessable();
    }

    public function test_TC_MAP_006(): void
    {
        $f = $this->farmer();
        $farm = Farm::create(['user_id' => $f->id, 'farm_name' => 'M6', 'barangay' => 'Balibago', 'farm_type' => 'Rainfed', 'farm_size_hectares' => 1.5]);
        $this->actingAs($f)->putJson(route('farmer.farms.map.update', $farm), ['boundary_coordinates' => [$this->pt(14.0350, 120.6550), $this->pt(14.0365, 120.6565), $this->pt(14.0350, 120.6565), $this->pt(14.0365, 120.6550)]])->assertUnprocessable();
    }

    public function test_TC_MAP_007(): void
    {
        $f = $this->farmer();
        $farm = Farm::create(['user_id' => $f->id, 'farm_name' => 'M7', 'barangay' => 'Balibago', 'farm_type' => 'Rainfed', 'farm_size_hectares' => 1.5]);
        $this->actingAs($f)->putJson(route('farmer.farms.map.update', $farm), ['boundary_coordinates' => [$this->pt(95.0, 120.655), $this->pt(14.035, 120.656), $this->pt(14.036, 120.655)]])->assertUnprocessable();
    }

    public function test_TC_MAP_008(): void
    {
        $f = $this->farmer();
        $farm = Farm::create(['user_id' => $f->id, 'farm_name' => 'M8', 'barangay' => 'Balibago', 'farm_type' => 'Rainfed', 'farm_size_hectares' => 1.5]);
        $this->actingAs($f)->putJson(route('farmer.farms.map.update', $farm), ['boundary_coordinates' => [$this->pt(14.0350, 120.6550), $this->pt(14.0350, 120.6570), $this->pt(14.0365, 120.6570), $this->pt(14.0365, 120.6550)]])->assertRedirect();
    }

    public function test_TC_MAP_009(): void
    {
        $f = $this->farmer();
        $farm = Farm::create(['user_id' => $f->id, 'farm_name' => 'M9', 'barangay' => 'Balibago', 'farm_type' => 'Rainfed', 'farm_size_hectares' => 1.5]);
        $this->actingAs($f)->delete(route('farmer.farms.map.destroy', $farm))->assertRedirect();
    }

    public function test_TC_MAP_010(): void
    {
        $f = $this->farmer();
        $farm = Farm::create(['user_id' => $f->id, 'farm_name' => 'M10', 'barangay' => 'Balibago', 'farm_type' => 'Rainfed', 'farm_size_hectares' => 1.5]);
        $ring = [$this->pt(14.0350, 120.6550), $this->pt(14.0350, 120.6565), $this->pt(14.0365, 120.6565), $this->pt(14.0365, 120.6550)];
        $statuses = [];
        for ($i = 1; $i <= 11; $i++) {
            $statuses[] = $this->actingAs($f)->putJson(route('farmer.farms.map.update', $farm), ['boundary_coordinates' => $ring])->getStatusCode();
        }
        $this->assertContains(429, $statuses);
    }

    public function test_TC_FVR_001(): void
    {
        $f = $this->farmer();
        Farm::create(['user_id' => $f->id, 'farm_name' => 'Verify Field', 'barangay' => 'Balibago', 'farm_type' => 'Rainfed', 'farm_size_hectares' => 1.5, 'verification_status' => Farm::VERIFICATION_PENDING]);
        $mao = User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE, 'barangay' => 'Balibago']);
        $this->actingAs($mao)->get(route('mao.farm-verification.index'))->assertOk()->assertSee('Verify Field');
    }

    public function test_TC_FVR_002(): void
    {
        $f = $this->farmer();
        $farm = Farm::create(['user_id' => $f->id, 'farm_name' => 'Verify Field', 'barangay' => 'Balibago', 'farm_type' => 'Rainfed', 'farm_size_hectares' => 1.5, 'verification_status' => Farm::VERIFICATION_PENDING]);
        $mao = User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE, 'barangay' => 'Balibago']);
        $this->actingAs($mao)->post(route('mao.farm-verification.approve', $farm))->assertRedirect();
        $this->assertSame(Farm::VERIFICATION_APPROVED, $farm->fresh()->verification_status);
    }

    public function test_TC_FVR_003(): void
    {
        $f = $this->farmer();
        $farm = Farm::create(['user_id' => $f->id, 'farm_name' => 'Reject Field', 'barangay' => 'Balibago', 'farm_type' => 'Rainfed', 'farm_size_hectares' => 1.5, 'verification_status' => Farm::VERIFICATION_PENDING]);
        $mao = User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE, 'barangay' => 'Balibago']);
        $this->actingAs($mao)->post(route('mao.farm-verification.reject', $farm), ['reason' => 'Area does not match barangay records.'])->assertRedirect();
        $this->assertSame(Farm::VERIFICATION_REJECTED, $farm->fresh()->verification_status);
    }

    public function test_TC_FVR_004(): void
    {
        $f = $this->farmer();
        $this->actingAs($f)->get(route('mao.farm-verification.index'))->assertForbidden();
    }

    public function test_TC_FVR_005(): void
    {
        $f = $this->farmer();
        $farm = Farm::create(['user_id' => $f->id, 'farm_name' => 'Cumba Field', 'barangay' => 'Cumba', 'farm_type' => 'Rainfed', 'farm_size_hectares' => 1.5, 'verification_status' => Farm::VERIFICATION_PENDING]);
        $head = User::factory()->maoHead()->create(['status' => User::STATUS_ACTIVE, 'privacy_agreed_at' => now()]);
        $this->actingAs($head)->post(route('mao.personnel.store'), [
            'name' => 'Scoped MAO',
            'email' => 'scopedfvr@test.local',
            'position' => 'Technician',
            'station_type' => User::STATION_TYPES[1] ?? User::STATION_TYPES[0],
            'barangays' => ['Balibago'],
        ])->assertRedirect();
        $scopedMao = User::where('email', 'scopedfvr@test.local')->firstOrFail();
        $scopedMao->forceFill(['privacy_agreed_at' => now(), 'must_change_password' => false])->save();
        $this->actingAs($scopedMao)->post(route('mao.farm-verification.approve', $farm))->assertForbidden();
    }
}
