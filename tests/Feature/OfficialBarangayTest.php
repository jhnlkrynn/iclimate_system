<?php

namespace Tests\Feature;

use App\Models\Farm;
use App\Models\User;
use App\Rules\OfficialBarangay;
use App\Support\LianBarangays;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * A plain "Poblacion" is never saved as a barangay: Lian has five (Barangay 1 (Pob.) to Barangay 5 (Pob.)), so the
 * forms that save a user's, profile's or farm's barangay ask which one (2026-12-01).
 */
class OfficialBarangayTest extends TestCase
{
    use RefreshDatabase;

    private const ASK = 'Choose which Poblacion barangay: Barangay 1 (Pob.) to Barangay 5 (Pob.).';

    public function test_the_rule_accepts_the_19_official_names_and_asks_which_poblacion(): void
    {
        foreach (LianBarangays::all() as $name) {
            $this->assertTrue(Validator::make(['barangay' => $name], ['barangay' => [new OfficialBarangay]])->passes(), $name);
        }
        foreach (['Poblacion', 'poblacion', ' POBLACION ', 'Brgy. Poblacion', 'Barangay Poblacion'] as $plain) {
            $errors = Validator::make(['barangay' => $plain], ['barangay' => [new OfficialBarangay]])->errors();
            $this->assertSame([self::ASK], $errors->get('barangay'), $plain);
        }
        $this->assertTrue(Validator::make(['barangay' => 'Atlantis'], ['barangay' => [new OfficialBarangay]])->fails());
        $this->assertTrue(Validator::make(['barangay' => null], ['barangay' => ['nullable', new OfficialBarangay]])->passes());
    }

    public function test_the_farmer_profile_and_farm_forms_refuse_a_plain_poblacion_and_save_barangay_3(): void
    {
        $farmer = User::factory()->create(['role' => User::ROLE_FARMER, 'barangay' => 'Prenza']);

        $this->actingAs($farmer)->patch(route('profile.update'), ['name' => $farmer->name, 'email' => $farmer->email, 'barangay' => 'Poblacion'])
            ->assertSessionHasErrors(['barangay' => self::ASK]);
        $this->assertSame('Prenza', $farmer->fresh()->barangay);

        $farm = ['farm_name' => 'Pob Farm', 'farm_type' => 'Irrigated', 'farm_size_value' => '1', 'farm_size_unit' => Farm::UNIT_HECTARES, 'association_status' => 'not_member'];
        $this->actingAs($farmer)->post(route('farmer.farms.store'), $farm + ['barangay' => 'Poblacion'])->assertSessionHasErrors(['barangay' => self::ASK]);
        $this->assertSame(0, Farm::query()->where('farm_name', 'Pob Farm')->count());

        $this->actingAs($farmer)->post(route('farmer.farms.store'), $farm + ['barangay' => 'Barangay 3 (Pob.)'])->assertSessionHasNoErrors();
        $this->assertSame('Barangay 3 (Pob.)', Farm::query()->where('farm_name', 'Pob Farm')->value('barangay'));
    }

    public function test_the_mobile_sign_up_refuses_a_plain_poblacion(): void
    {
        $this->postJson('/api/mobile/register', ['name' => 'Pob Farmer', 'email' => 'pob@example.test', 'password' => 'Str0ng!Passw0rd-x', 'password_confirmation' => 'Str0ng!Passw0rd-x',
            'barangay' => 'Poblacion'])->assertUnprocessable()->assertJsonPath('errors.barangay.0', self::ASK);
    }
}
