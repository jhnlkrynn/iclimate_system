<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Panel revision 12: the MAO Dashboard and Farmer Home list every month of the wet and the dry season. */
class SeasonMonthsListTest extends TestCase
{
    use RefreshDatabase;

    /** @return list<string> the words of the list, without the markup */
    private function words(string $html): array
    {
        $this->assertSame(1, preg_match_all('/<section class="sm-card".*?<\/section>/s', $html, $m), 'one season list on the page');

        return array_values(array_filter(array_map('trim', preg_split('/\n/', strip_tags($m[0][0])))));
    }

    private function farmer(string $language = 'en'): User
    {
        return User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'barangay' => 'Balibago', 'privacy_agreed_at' => now(), 'preferred_language' => $language]);
    }

    public function test_both_dashboards_list_the_months_and_mark_the_season_of_today(): void
    {
        $this->travelTo('2026-12-30 10:00:00');
        $expected = ['Wet and dry season months', 'Wet season', 'May', 'June', 'July', 'August', 'September', 'October',
            'Dry season', 'Now', 'November', 'December', 'January', 'February', 'March', 'April'];

        $mao = User::factory()->create(['role' => User::ROLE_MAO, 'is_mao_head' => true]);
        $this->assertSame($expected, $this->words($this->actingAs($mao)->get(route('mao.dashboard'))->assertOk()->getContent()));
        $this->assertSame($expected, $this->words($this->actingAs($this->farmer())->get(route('farmer.dashboard'))->assertOk()->getContent()));
    }

    public function test_the_mark_moves_to_the_wet_season_in_may(): void
    {
        $this->travelTo('2027-05-01 10:00:00');
        $words = $this->words($this->actingAs($this->farmer())->get(route('farmer.dashboard'))->assertOk()->getContent());

        $this->assertSame(['Wet season', 'Now', 'May'], array_slice($words, 1, 3));
    }
}
