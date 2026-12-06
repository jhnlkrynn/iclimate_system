<?php

namespace Tests\Feature\Sqa20261205;

use App\Models\FarmerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** SQA run 2026-12-05: TC-RPT-019 (user list print), TC-RPT-020 (Harvest Training CSV, covered in HarvestTrainingPageTest too). */
class ReportsTest extends TestCase
{
    use RefreshDatabase;

    public function test_TC_RPT_019_the_user_list_prints_every_user_matching_the_current_filters(): void
    {
        $head = User::factory()->maoPersonnel()->create(['name' => 'Head Staff', 'status' => User::STATUS_ACTIVE, 'is_mao_head' => true, 'privacy_agreed_at' => now()]);
        foreach (['Ana Cumba', 'Ben Cumba', 'Carl Cumba'] as $name) {
            $user = User::factory()->farmer()->create(['name' => $name, 'status' => User::STATUS_APPROVED, 'barangay' => 'Cumba']);
            FarmerProfile::create(['user_id' => $user->id, 'full_name' => $name, 'barangay' => 'Cumba', 'farm_type' => 'Irrigated']);
        }
        User::factory()->farmer()->create(['name' => 'Maria Santos', 'status' => User::STATUS_APPROVED, 'barangay' => 'Balibago']);
        User::factory()->farmer()->create(['name' => 'Dina Pending', 'status' => User::STATUS_PENDING, 'barangay' => 'Cumba']);

        $filters = ['role' => 'farmer', 'status' => User::STATUS_APPROVED, 'barangay' => 'Cumba', 'sort' => 'name_desc'];
        $list = $this->actingAs($head)->get(route('users.index', $filters))->assertOk();
        $list->assertSee(route('users.index', $filters + ['print' => 1]));   // escaped as in the page (&amp;)

        $print = $this->actingAs($head)->get(route('users.index', $filters + ['print' => 1]))->assertOk();
        $print->assertSeeInOrder(['Carl Cumba', 'Ben Cumba', 'Ana Cumba']);   // the list's sort (Name Z–A)
        $print->assertDontSee('Maria Santos')->assertDontSee('Dina Pending')->assertDontSee('Head Staff');
        // The printed page names the filters it was made with.
        $print->assertSee('Cumba')->assertSee('Approved')->assertSee('Name Z–A');

        // Ordinary MAO staff still cannot open the user list, printed or not.
        $staff = User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE, 'privacy_agreed_at' => now()]);
        $this->actingAs($staff)->get(route('users.index', ['print' => 1]))->assertForbidden();
    }
}
