<?php

namespace Tests\Feature\Sqa20261205;

use App\Models\Farm;
use App\Models\FarmerProfile;
use App\Models\Notification;
use App\Models\User;
use App\Support\LocalDate;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** SQA run 2026-12-05: TC-LOC-001 (no English labels left for a Filipino reader) and TC-LOC-002 (Filipino month names). */
class LocalizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['*' => Http::response([], 500)]);
        $this->travelTo(CarbonImmutable::parse('2026-12-05 09:30', 'Asia/Manila'));
    }

    private function farmer(string $language): User
    {
        $farmer = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'barangay' => 'Cumba', 'privacy_agreed_at' => now(), 'preferred_language' => $language]);
        FarmerProfile::create(['user_id' => $farmer->id, 'full_name' => $farmer->name, 'barangay' => 'Cumba', 'farm_type' => 'Irrigated']);
        Farm::create(['user_id' => $farmer->id, 'farm_name' => 'Bukid', 'barangay' => 'Cumba', 'farm_type' => 'Irrigated', 'farm_size_hectares' => 1.5,
            'farm_size_method' => Farm::SIZE_EXACT, 'is_primary' => true, 'verification_status' => Farm::VERIFICATION_APPROVED]);
        Notification::query()->create(['user_id' => $farmer->id, 'title' => 'Paalala', 'message' => 'Mensahe', 'type' => 'Announcement', 'is_read' => false])
            ->forceFill(['created_at' => CarbonImmutable::parse('2026-11-28 14:05', 'Asia/Manila')->utc()])->save();

        return $farmer;
    }

    /** The visible text of the page's main area (scripts and styles left out). */
    private function mainText(User $user, string $url): string
    {
        $html = $this->actingAs($user)->withCookie('farmer_language', (string) $user->preferred_language)->get($url)->assertOk()->getContent();
        $html = (string) preg_replace('#<(script|style|svg)\b.*?</\1>#si', ' ', $html);
        preg_match('#<main\b.*</main>#si', $html, $main);

        return html_entity_decode(strip_tags((string) preg_replace('#<#', ' <', $main[0] ?? $html)));
    }

    public static function pages(): array
    {
        return [
            '/profile' => ['/profile', ['Profile Center', 'Manage your account information', 'Profile photo', 'Upload photo', 'Profile Information',
                'Registered barangay', 'Select your exact barangay', 'Farm size (hectares)', 'Update Password', 'Current Password', 'Delete Account',
                'Are you sure you want to delete your account?']],
            '/notifications' => ['/notifications', ['Farmer Notifications', 'Mark All as Read', 'Unread', 'Apply Filters', 'All Notifications',
                'Showing 1', 'Announcement', 'Mark as Read', 'Nov 28']],
            '/farmer/planting-schedules/create' => ['/farmer/planting-schedules/create', ['Farmer Calendar', 'Add My Planting Plan', 'Season guide',
                'Planting date', 'Expected harvest date', 'Only know the month?', 'Choose season', 'Type of farm', 'Planting stage', 'Automatic from dates',
                'Total tons harvested', 'Date harvested', 'Notes (optional)', 'Save Schedule']],
        ];
    }

    #[DataProvider('pages')]
    public function test_TC_LOC_001_no_english_labels_for_a_farmer_who_reads_filipino(string $url, array $english): void
    {
        $text = $this->mainText($this->farmer('fil'), $url);
        foreach ($english as $label) {
            $this->assertStringNotContainsString($label, $text, "\"{$label}\" is still in English on {$url}");
        }
    }

    #[DataProvider('pages')]
    public function test_TC_LOC_001_english_is_unchanged_for_a_farmer_who_reads_english(string $url, array $english): void
    {
        $text = $this->mainText($this->farmer('en'), $url);
        foreach (array_slice($english, 0, 3) as $label) {
            $this->assertStringContainsString($label, $text);
        }
    }

    /** Every line of text (and placeholder / aria-label / title / alt) on the page, for one language. */
    private function allLines(User $user, string $language, string $url): array
    {
        app()->setLocale('en');
        $this->flushSession();
        // The language picker (the same request the top bar sends).
        $this->actingAs($user)->post(route('farmer.dashboard.language'), ['language' => $language])->assertRedirect();
        $html = $this->actingAs($user)->withCookie('farmer_language', $language)->get($url)->assertOk()->getContent();
        // TC-LOC-001 (2026-12-08): <template> contents are kept: pop-up shells (loading / error states) live there.
        $html = (string) preg_replace('#<(script|style|svg)\b.*?</\1>#si', ' ', $html);
        preg_match_all('#(?:placeholder|aria-label|title|alt)="([^"]+)"#i', $html, $attrs);
        $text = html_entity_decode(strip_tags((string) preg_replace('#<(br|p|div|li|h\d|label|option|button|a|td|th|span|small|strong|dt|dd|summary|legend|time)\b#i', "\n<$1", $html)));

        return array_values(array_unique(array_filter(array_map(fn ($line) => trim((string) preg_replace('/\s+/', ' ', $line)), array_merge(explode("\n", $text), $attrs[1])))));
    }

    public function test_TC_LOC_001_every_farmer_page_has_no_text_left_in_english(): void
    {
        // 16 pages in two languages switch the language 32 times: more than its 20-a-minute limit, which is not what this checks.
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $farmer = $this->farmer('fil');
        $farm = Farm::query()->where('user_id', $farmer->id)->firstOrFail();
        \App\Models\FarmerPlantingSchedule::create(['user_id' => $farmer->id, 'farm_id' => $farm->id, 'planting_date' => '2026-11-01', 'scheduled_harvest_date' => '2027-03-01',
            'season' => 'Dry', 'farm_type' => 'Irrigated', 'barangay' => 'Cumba']);
        $pages = ['/farmer/dashboard', '/heat-map', '/planting-advisories', '/analysis/yield', '/farmer/my-farm', '/farmer/explore-results', '/rice-varieties',
            '/messages', '/profile', '/farmer/farms/create', '/notifications', '/farmer/survey', '/calendar', '/farmer/planting-schedules/create', '/farmer/my-reports', '/usability-survey'];
        // Names and data (people, farms, places, offices, the language names in the language picker) and the seed terms PhilRice
        // also uses in Filipino (hybrid, inbred, amylose) read the same in both, as does the loanword Email. "Password" and the
        // menu's "Home" are no longer allowed (TC-LOC-001, 2026-12-08: the owner asked for Filipino words for both).
        $data = '/^(System Usability Scale$|Email$|Hybrid$|Inbred|Amylose|Bukid|Cumba|Paalala|Mensahe|Farm 1|Barangay$|English$|Filipino$|Municipal Agricultur(e|al) Office|BatStateU|© \d{4} iClimate|iClimate|Climora|Lian\b|'.preg_quote($farmer->name, '/').'|'.implode('|', array_map(fn ($b) => preg_quote($b, '/').'$', array_keys(\App\Support\LianBarangays::options(false)))).')/';
        foreach ($pages as $url) {
            $english = $this->allLines($farmer, 'en', $url);
            $same = array_filter(array_intersect($this->allLines($farmer, 'fil', $url), $english),
                fn (string $line): bool => preg_match('/[a-z]{3,}/', $line) === 1 && preg_match($data, $line) !== 1);
            $this->assertSame([], array_values($same), "{$url}: still the same as in English");
        }
    }

    public function test_TC_LOC_002_one_formatter_gives_filipino_month_names(): void
    {
        $date = CarbonImmutable::parse('2026-12-05 14:30', 'Asia/Manila');

        $this->assertSame('Dis 5, 2026 · 2:30 PM', LocalDate::format($date, 'M j, Y · g:i A', 'fil'));
        $this->assertSame('Disyembre 2026', LocalDate::format($date, 'F Y', 'fil'));
        $this->assertSame('Sabado, Disyembre 5', LocalDate::format($date, 'l, F j', 'fil'));
        $this->assertSame('Dec 5, 2026 · 2:30 PM', LocalDate::format($date, 'M j, Y · g:i A', 'en'), 'English is PHP format()');
        $this->assertSame('Dis 5', $date->localFormat('M j', 'fil'), 'the Carbon macro is the same formatter');
        $this->assertSame('', LocalDate::format(null, 'M j'));

        app()->setLocale('fil');
        $this->assertSame('Enero 2027', CarbonImmutable::parse('2027-01-10')->localFormat('F Y'), 'the app locale is used by default');
    }

    public function test_TC_LOC_002_farmer_pages_show_filipino_months(): void
    {
        $farmer = $this->farmer('fil');
        $notifications = $this->mainText($farmer, '/notifications');
        $this->assertStringContainsString('Nob 28, 2026 · 2:05 PM', $notifications);

        // The advisory list's "valid from – until" dates (the 12-05 run saw "Dec 10, 2026" there).
        $mao = User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE, 'privacy_agreed_at' => now()]);
        \App\Models\PlantingAdvisory::factory()->create([
            'title' => 'Payo sa pagtatanim', 'target_scope' => 'municipality', 'target_barangay' => null,
            'status' => \App\Models\PlantingAdvisory::STATUS_PUBLISHED, 'published_at' => now()->subHour(), 'posted_by' => $mao->id,
            'valid_from' => CarbonImmutable::parse('2026-12-05 08:00', 'Asia/Manila')->utc(), 'valid_until' => CarbonImmutable::parse('2026-12-10 17:00', 'Asia/Manila')->utc(),
            'type' => 'Climate', 'advisory_type' => 'climate', 'severity' => 'information', 'metadata' => ['scope_type' => 'municipality', 'scope_name' => 'Lian'],
        ]);
        $advisories = $this->mainText($farmer, route('planting-advisories.index'));
        $this->assertStringContainsString('Payo sa pagtatanim', $advisories);
        $this->assertStringContainsString('Dis 10, 2026', $advisories);
        $this->assertDoesNotMatchRegularExpression('/\b(Jan|Feb|Mar|Apr|Jun|Jul|Aug|Sep|Oct|Nov|Dec) \d/', $advisories);

        $calendar = $this->mainText($farmer, route('calendar.index'));
        $this->assertStringContainsString('Disyembre 2026', $calendar);
        $this->assertStringNotContainsString('December 2026', $calendar);

        // A staff member (English) still reads English months on the same calendar (their own session, a new request).
        app()->setLocale('en'); // the app default (.env APP_LOCALE); setLocale() also rewrote config('app.locale')
        $mao = User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE, 'privacy_agreed_at' => now()]);
        $this->flushSession();
        $this->assertStringContainsString('December 2026', $this->mainText($mao, route('calendar.index')));
    }
}
