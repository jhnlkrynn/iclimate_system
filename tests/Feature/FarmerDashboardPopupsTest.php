<?php

namespace Tests\Feature;

use App\Models\FarmBoundary;
use App\Models\FarmerPlantingSchedule;
use App\Models\FarmerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** What the farmer dashboard's Add Farm Size, Update Profile and Map My Farm pop-ups save, and for whom. */
class FarmerDashboardPopupsTest extends TestCase
{
    use RefreshDatabase;

    private const OUTLINE = [['lat' => 14.0300, 'lng' => 120.6500], ['lat' => 14.0310, 'lng' => 120.6500], ['lat' => 14.0310, 'lng' => 120.6512], ['lat' => 14.0300, 'lng' => 120.6512]];

    private function farmer(?float $area = null, array $attributes = []): User
    {
        $user = User::factory()->create($attributes + ['role' => User::ROLE_FARMER, 'name' => 'Juan Dela Cruz', 'barangay' => 'Binubusan']);
        FarmerProfile::factory()->create(['user_id' => $user->id, 'full_name' => $user->name, 'barangay' => 'Binubusan', 'farm_area' => $area, 'farm_type' => 'Rainfed']);

        return $user;
    }

    private function profileData(array $changes = []): array
    {
        return $changes + ['name' => 'Juan Dela Cruz', 'email' => 'juan@example.com', 'contact_number' => '0917 123 4567', 'address' => 'Purok 2', 'barangay' => 'Binubusan', 'farm_type' => 'Rainfed'];
    }

    // ------------------------------------------------------------ Add Farm Size

    public function test_farm_size_is_saved_on_the_signed_in_farmers_one_profile(): void
    {
        $farmer = $this->farmer();
        $other = $this->farmer(4.0);

        $this->actingAs($farmer)->postJson(route('farmer.dashboard.farm-size'), ['farm_area' => '1.5', 'user_id' => $other->id, 'farmer_profile_id' => $other->farmerProfile->id])
            ->assertOk()
            ->assertJson(['message' => 'Farm size saved successfully.', 'values' => ['farm_area' => '1.50']]);
        $this->actingAs($farmer)->postJson(route('farmer.dashboard.farm-size'), ['farm_area' => '2.75'])->assertOk();

        $this->assertSame(1, FarmerProfile::query()->where('user_id', $farmer->id)->count());      // updated, never duplicated
        $this->assertSame('2.75', $farmer->farmerProfile()->first()->farm_area);
        $this->assertSame('4.00', $other->farmerProfile()->first()->farm_area);
    }

    public function test_farm_information_also_saves_the_farm_type_when_it_is_sent(): void
    {
        $farmer = $this->farmer(1.0);                                                               // Rainfed

        $this->actingAs($farmer)->postJson(route('farmer.dashboard.farm-size'), ['farm_area' => '2', 'farm_type' => 'Irrigated'])
            ->assertOk()->assertJson(['message' => 'Farm information saved successfully.', 'values' => ['farm_area' => '2.00', 'farm_type' => 'Irrigated']]);
        $this->assertSame(['2.00', 'Irrigated'], [$farmer->farmerProfile()->first()->farm_area, $farmer->farmerProfile()->first()->farm_type]);

        // Left unchosen (or not sent at all, as from "Add farm size") the saved farm type stays.
        $this->actingAs($farmer)->postJson(route('farmer.dashboard.farm-size'), ['farm_area' => '2.5', 'farm_type' => ''])->assertOk();
        $this->actingAs($farmer)->postJson(route('farmer.dashboard.farm-size'), ['farm_area' => '2.5'])->assertOk()->assertJsonPath('values.farm_type', 'Irrigated');
        $this->assertSame('Irrigated', $farmer->farmerProfile()->first()->farm_type);

        $this->actingAs($farmer)->postJson(route('farmer.dashboard.farm-size'), ['farm_area' => '2.5', 'farm_type' => 'Hydroponic'])
            ->assertStatus(422)->assertJsonPath('errors.farm_type.0', 'Please choose a water source from the list.');
    }

    public function test_farm_size_must_be_a_number_above_zero(): void
    {
        $farmer = $this->farmer(1.25);

        // SQA 2026-12-04 (TC-FDB-018, TC-USB-004): each message says what is wrong and how to fix it.
        foreach ([null => 'Enter your farm size in hectares as a number, for example 1.5.', '' => 'Enter your farm size in hectares as a number, for example 1.5.',
            'abc' => 'Enter your farm size in hectares as a number, for example 1.5.', '0' => 'Farm size must be greater than 0 hectares. Enter the size of your farm, for example 1.5.',
            '-1' => 'Farm size must be greater than 0 hectares. Enter the size of your farm, for example 1.5.', '10001' => 'Farm size can be up to 10,000 hectares. Check the number you entered.'] as $area => $message) {
            $this->actingAs($farmer)->postJson(route('farmer.dashboard.farm-size'), ['farm_area' => $area === '' ? null : (string) $area])
                ->assertStatus(422)->assertJsonPath('errors.farm_area.0', $message);
        }
        $this->actingAs($farmer)->postJson(route('farmer.dashboard.farm-size'), ['farm_area' => '1.234'])
            ->assertStatus(422)->assertJsonPath('errors.farm_area.0', 'Please use up to 2 decimal places, for example 1.50.');

        $this->assertSame('1.25', $farmer->farmerProfile()->first()->farm_area);
    }

    public function test_farm_size_fills_a_current_plan_that_has_none_but_leaves_a_set_one_alone(): void
    {
        $plan = fn (User $farmer, ?float $area) => FarmerPlantingSchedule::query()->create([
            'user_id' => $farmer->id, 'planting_date' => now()->subDays(5)->toDateString(), 'scheduled_harvest_date' => now()->addDays(110)->toDateString(),
            'season' => 'Wet', 'farm_type' => 'Rainfed', 'farm_area_hectares' => $area,
        ]);
        $empty = $plan($first = $this->farmer(), null);
        $set = $plan($second = $this->farmer(), 3.0);

        $this->actingAs($first)->postJson(route('farmer.dashboard.farm-size'), ['farm_area' => '1.5'])->assertOk();
        $this->actingAs($second)->postJson(route('farmer.dashboard.farm-size'), ['farm_area' => '1.5'])->assertOk();

        $this->assertSame('1.50', $empty->refresh()->farm_area_hectares);
        $this->assertSame('3.00', $set->refresh()->farm_area_hectares);
    }

    // ------------------------------------------------------------ Update Profile

    public function test_profile_updates_the_account_and_the_farmers_profile_record(): void
    {
        $farmer = $this->farmer(2.0);

        $this->actingAs($farmer)->postJson(route('farmer.dashboard.profile'), $this->profileData([
            'name' => 'Juan P. Dela Cruz', 'email' => '  Juan.New@Example.com ', 'barangay' => 'Luyahan', 'farm_type' => 'Irrigated',
        ]))->assertOk()->assertJson(['message' => 'Profile updated successfully.', 'values' => ['name' => 'Juan P. Dela Cruz', 'email' => 'juan.new@example.com', 'barangay' => 'Luyahan', 'farm_type' => 'Irrigated']]);

        $farmer->refresh();
        $this->assertSame(['Juan P. Dela Cruz', 'juan.new@example.com', '0917 123 4567', 'Purok 2', 'Luyahan'], [$farmer->name, $farmer->email, $farmer->contact_number, $farmer->address, $farmer->barangay]);
        $this->assertSame(1, FarmerProfile::query()->where('user_id', $farmer->id)->count());      // no second profile
        $profile = $farmer->farmerProfile()->first();
        $this->assertSame(['Juan P. Dela Cruz', '0917 123 4567', 'Purok 2', 'Luyahan', 'Irrigated'], [$profile->full_name, $profile->contact_number, $profile->address, $profile->barangay, $profile->farm_type]);
        $this->assertSame('2.00', $profile->farm_area);                                             // not this pop-up's to change
    }

    public function test_profile_fields_are_validated_with_messages_under_each_field(): void
    {
        $farmer = $this->farmer();
        User::factory()->create(['email' => 'taken@example.com']);

        $this->actingAs($farmer)->postJson(route('farmer.dashboard.profile'), $this->profileData([
            'name' => '', 'email' => 'not-an-email', 'contact_number' => 'call me', 'barangay' => 'Makati', 'farm_type' => 'Hydroponic',
        ]))->assertStatus(422)
            ->assertJsonPath('errors.name.0', 'Please enter your full name.')
            ->assertJsonPath('errors.email.0', 'Please enter a valid email address.')
            ->assertJsonPath('errors.contact_number.0', 'Please enter a valid contact number, for example 0917 123 4567.')
            ->assertJsonPath('errors.barangay.0', 'Please choose a barangay from the list.')
            ->assertJsonPath('errors.farm_type.0', 'Please choose a water source from the list.');
        $this->actingAs($farmer)->postJson(route('farmer.dashboard.profile'), $this->profileData(['email' => 'taken@example.com']))
            ->assertStatus(422)->assertJsonPath('errors.email.0', 'This email address is already used by another account.');

        $this->assertSame('Juan Dela Cruz', $farmer->refresh()->name);
    }

    public function test_profile_keeps_the_saved_barangay_and_farm_type_when_they_are_left_unchosen(): void
    {
        $farmer = $this->farmer();

        $this->actingAs($farmer)->postJson(route('farmer.dashboard.profile'), $this->profileData(['barangay' => '', 'farm_type' => '', 'contact_number' => '', 'address' => '']))->assertOk();

        $profile = $farmer->farmerProfile()->first();
        $this->assertSame(['Binubusan', 'Rainfed'], [$profile->barangay, $profile->farm_type]);
        $this->assertNull($farmer->refresh()->contact_number);
    }

    public function test_profile_changes_only_the_signed_in_farmer(): void
    {
        $farmer = $this->farmer();
        $other = $this->farmer(null, ['name' => 'Maria Santos']);

        $this->actingAs($farmer)->postJson(route('farmer.dashboard.profile'), $this->profileData(['name' => 'Changed Name', 'user_id' => $other->id, 'id' => $other->id]))->assertOk();

        $this->assertSame('Changed Name', $farmer->refresh()->name);
        $this->assertSame('Maria Santos', $other->refresh()->name);
        $this->assertSame(User::ROLE_FARMER, $farmer->role);                                        // a role sent along would be ignored too
    }

    // ------------------------------------------------------------ Map My Farm

    // ------------------------------------------------------------ Map My Farm: Lian only, barangay from the map

    /** @return array<int, array{lat: float, lng: float}> a small square field around a position */
    private function field(float $lat, float $lng, float $half = 0.0004): array
    {
        return [['lat' => $lat - $half, 'lng' => $lng - $half], ['lat' => $lat - $half, 'lng' => $lng + $half], ['lat' => $lat + $half, 'lng' => $lng + $half], ['lat' => $lat + $half, 'lng' => $lng - $half]];
    }

    private function saveMap(User $farmer, array $data)
    {
        return $this->actingAs($farmer)->postJson(route('farmer.dashboard.farm-map'), $data);
    }

    // ------------------------------------------------------------ access

    public function test_only_signed_in_farmers_can_use_the_pop_ups(): void
    {
        $requests = [
            'farmer.dashboard.farm-size' => ['farm_area' => '1.5'],
            'farmer.dashboard.profile' => $this->profileData(),
            'farmer.dashboard.farm-map' => ['boundary_coordinates' => self::OUTLINE],
        ];

        foreach ($requests as $route => $data) {
            $this->postJson(route($route), $data)->assertUnauthorized();
        }
        foreach ([User::ROLE_MAO] as $role) {
            $staff = User::factory()->create(['role' => $role]);
            foreach ($requests as $route => $data) {
                $this->actingAs($staff)->postJson(route($route), $data)->assertForbidden();
            }
        }

        $this->assertSame(0, FarmerProfile::query()->count());
    }
}
