<?php

namespace Tests\Feature\Sqa20261208;

use App\Models\Farm;
use App\Models\FarmerProfile;
use App\Models\PlantingAdvisory;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * TC-LOC-001 (2026-12-08): the labels the owner named ("Loading advisory details…", "Unable to load advisory details.",
 * "Retry", "Close", "Advisory" on My Reports, "Password" on Profile, "Home" in the top bar), the words the page scripts
 * show (lang/<language>/js.php, printed as <script id="icJsText">) and the Messages conversation area, for a farmer who
 * reads Filipino. The English pages stay English.
 */
class LocalizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['*' => Http::response([], 500)]);
        $this->travelTo(CarbonImmutable::parse('2026-12-08 09:30', 'Asia/Manila'));
    }

    private function farmer(string $language): User
    {
        $farmer = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'barangay' => 'Cumba', 'privacy_agreed_at' => now(), 'preferred_language' => $language]);
        FarmerProfile::create(['user_id' => $farmer->id, 'full_name' => $farmer->name, 'barangay' => 'Cumba', 'farm_type' => 'Irrigated']);
        Farm::create(['user_id' => $farmer->id, 'farm_name' => 'Bukid', 'barangay' => 'Cumba', 'farm_type' => 'Irrigated', 'farm_size_hectares' => 1.5,
            'farm_size_method' => Farm::SIZE_EXACT, 'is_primary' => true, 'verification_status' => Farm::VERIFICATION_APPROVED]);
        // One published advisory for Cumba, so My Reports shows its advisory table.
        PlantingAdvisory::factory()->create(['target_barangay' => 'Cumba', 'status' => PlantingAdvisory::STATUS_PUBLISHED, 'published_at' => now()->subDay()]);

        return $farmer;
    }

    private function page(User $user, string $url): string
    {
        return $this->actingAs($user)->withCookie('farmer_language', (string) $user->preferred_language)->get($url)->assertOk()->getContent();
    }

    /** The words the page scripts get (the <script id="icJsText"> block). */
    private function scriptWords(string $html): array
    {
        $this->assertSame(1, preg_match('#<script type="application/json" id="icJsText">(.*?)</script>#s', $html, $m), 'the page has no icJsText block');

        return json_decode($m[1], true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_TC_LOC_001_advisory_pop_up_loading_and_error_states_are_in_filipino(): void
    {
        $html = $this->page($this->farmer('fil'), '/planting-advisories');

        foreach (['Nilo-load ang mga detalye ng payo…', 'Hindi ma-load ang mga detalye ng payo.', 'May nangyaring mali.',
            'Pakisuri ang iyong koneksyon at subukan ulit.', 'data-fad-retry>Subukan ulit</button>', 'data-fad-close>Isara</button>', 'aria-label="Isara ang payo"'] as $filipino) {
            $this->assertStringContainsString($filipino, $html);
        }
        foreach (['Loading advisory details', 'Unable to load advisory details', 'data-fad-retry>Retry<', 'data-fad-close>Close<', 'Close advisory',
            'Something went wrong.', 'Please check your connection'] as $english) {
            $this->assertStringNotContainsString($english, $html);
        }

        $words = $this->scriptWords($html);
        $this->assertSame('Subukan ulit', $words['retry']);
        $this->assertSame('Isara', $words['close']);
        $this->assertSame('Sine-save ang iyong sagot…', $words['adv_saving']);
        $this->assertSame('Payo', $words['notif_types.Advisory']);
    }

    public function test_TC_LOC_001_english_reader_keeps_the_english_words(): void
    {
        $farmer = $this->farmer('en');
        $html = $this->page($farmer, '/planting-advisories');
        $this->assertStringContainsString('Loading advisory details…', $html);
        $this->assertStringContainsString('data-fad-retry>Retry</button>', $html);
        $this->assertSame('Retry', $this->scriptWords($html)['retry']);
        $this->assertStringContainsString('<th>Advisory</th>', $this->page($farmer, '/farmer/my-reports'));
        $this->assertMatchesRegularExpression('/>\s*Home\s*</', $this->page($farmer, '/farmer/dashboard'));
    }

    public function test_TC_LOC_001_my_reports_profile_and_top_bar_labels_are_in_filipino(): void
    {
        $farmer = $this->farmer('fil');

        $reports = $this->page($farmer, '/farmer/my-reports');
        $this->assertStringContainsString('<th>Payo</th>', $reports);
        $this->assertStringNotContainsString('<th>Advisory</th>', $reports);

        $profile = $this->page($farmer, '/profile');
        $this->assertStringContainsString('Kontrasenyas (password)', $profile);
        $this->assertDoesNotMatchRegularExpression('/>\s*Password\s*</', $profile);

        $dashboard = $this->page($farmer, '/farmer/dashboard');
        $this->assertMatchesRegularExpression('/>\s*Tahanan\s*</', $dashboard);
        $this->assertDoesNotMatchRegularExpression('/>\s*Home\s*</', $dashboard);
        $this->assertStringNotContainsString('<title>Home', $dashboard);
    }

    public function test_TC_LOC_001_the_messages_conversation_area_is_in_filipino(): void
    {
        $farmer = $this->farmer('fil');
        $mao = User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE, 'privacy_agreed_at' => now()]);
        $url = $this->actingAs($farmer)->post(route('messages.store'), ['recipient_id' => $mao->id, 'body' => 'Magandang araw po'])
            ->assertRedirect()->headers->get('Location');

        $html = $this->page($farmer, (string) parse_url((string) $url, PHP_URL_PATH));

        foreach (['placeholder="Mag-type ng mensahe..."', 'aria-label="Ipadala"', 'aria-label="Maglakip ng file"', 'Pindutin ang Enter para ipadala',
            '>Bawiin</button>', 'Pana-panahong sinusuri ang mga bagong mensahe'] as $filipino) {
            $this->assertStringContainsString($filipino, $html);
        }
        // Also the page's own script (it redraws the area when another conversation is opened).
        foreach (['Type a message...', 'Press Enter to send', '>Unsend<', 'Polling updates active', 'Live updates on', 'Loading conversation...',
            'Failed to send —', "'You'", 'is typing...', 'Attach a file'] as $english) {
            $this->assertStringNotContainsString($english, $html);
        }
    }

    public function test_TC_LOC_001_every_script_word_has_a_filipino_copy(): void
    {
        $en = Arr::dot(require lang_path('en/js.php'));
        $fil = Arr::dot(require lang_path('fil/js.php'));
        $this->assertSame([], array_values(array_diff(array_keys($en), array_keys($fil))), 'keys missing in lang/fil/js.php');
        $this->assertSame([], array_values(array_diff(array_keys($fil), array_keys($en))), 'keys missing in lang/en/js.php');

        $enLive = (require lang_path('en/messages.php'))['live'];
        $filLive = (require lang_path('fil/messages.php'))['live'];
        $this->assertEqualsCanonicalizing(array_keys($enLive), array_keys($filLive));

        // Words, not names: only the loanword "Account" may read the same.
        $same = array_keys(array_filter($en, fn ($value, $key) => $fil[$key] === $value && preg_match('/[a-z]{3,}/i', (string) $value), ARRAY_FILTER_USE_BOTH));
        $this->assertSame(['notif_types.Account'], array_values($same));
    }
}
