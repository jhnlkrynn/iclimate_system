<?php

namespace Tests\Feature\TestCaseDoc;

use App\Models\Farm;
use App\Models\Report;
use App\Models\SystemLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class Section16SecurityTest extends TestCase
{
    use RefreshDatabase;

    private function farmer(): User
    {
        return User::factory()->farmer()->create([
            'email' => 'secfarmer' . uniqid() . '@test.local',
            'password' => Hash::make('ValidPass2026!'),
            'status' => User::STATUS_APPROVED,
            'barangay' => 'Balibago',
            'privacy_agreed_at' => now(),
        ]);
    }

    private function mao(): User
    {
        return User::factory()->maoPersonnel()->create([
            'status' => User::STATUS_ACTIVE,
            'privacy_agreed_at' => now(),
        ]);
    }

    public function test_TC_SEC_001(): void
    {
        $farmer = $this->farmer();
        foreach (['/mao/dashboard', '/mao/farmer-approvals', '/mao/alerts', '/mao/personnel', '/mao/activity-log', '/reports', '/users'] as $url) {
            $this->actingAs($farmer)->get($url)->assertForbidden();
        }
    }

    public function test_TC_SEC_002(): void
    {
        $mao = $this->mao();
        $this->actingAs($mao)->get('/farmer/my-farm')->assertForbidden();
    }

    public function test_TC_SEC_003(): void
    {
        $this->get('/farmer/dashboard')->assertRedirect('/login');
        $this->get('/mao/dashboard')->assertRedirect('/login');
    }

    public function test_TC_SEC_004(): void
    {
        $farmer = $this->farmer();
        $other = $this->farmer();
        $otherFarm = Farm::create(['user_id' => $other->id, 'farm_name' => 'Secret', 'barangay' => 'Balibago', 'farm_type' => 'Rainfed', 'farm_size_hectares' => 1.0]);
        $rIdor = $this->actingAs($farmer)->get(route('farmer.farms.edit', $otherFarm));
        $this->assertTrue(in_array($rIdor->getStatusCode(), [403, 404], true));
    }

    public function test_TC_SEC_005(): void
    {
        $farmer = $this->farmer();
        $this->actingAs($farmer)->patch(route('profile.update'), [
            'name' => $farmer->name,
            'email' => $farmer->email,
            'status' => User::STATUS_INACTIVE,
        ])->assertRedirect();
        $this->assertSame(User::STATUS_APPROVED, $farmer->fresh()->status);
    }

    public function test_TC_SEC_006(): void
    {
        $farmer = $this->farmer();
        $this->actingAs($farmer)->patch(route('profile.update'), [
            'name' => $farmer->name,
            'email' => $farmer->email,
            'role' => User::ROLE_MAO,
        ])->assertRedirect();
        $this->assertSame(User::ROLE_FARMER, $farmer->fresh()->role);
    }

    public function test_TC_SEC_007(): void
    {
        $this->post('/login', ['email' => "' OR '1'='1", 'password' => "' OR '1'='1"])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_TC_SEC_008(): void
    {
        $farmer = $this->farmer();
        Farm::create(['user_id' => $farmer->id, 'farm_name' => '<script>alert(1)</script>', 'barangay' => 'Balibago', 'farm_type' => 'Rainfed', 'farm_size_hectares' => 1.0]);
        $rXss = $this->actingAs($farmer)->get(route('farmer.my-farm'))->assertOk();
        $this->assertStringNotContainsString('<script>alert(1)</script>', $rXss->getContent());
    }

    public function test_TC_SEC_010(): void
    {
        $lifetime = (int) config('session.lifetime', 120);
        $this->assertSame(120, $lifetime);
        $handler = new \Illuminate\Session\DatabaseSessionHandler(
            \Illuminate\Support\Facades\DB::connection(),
            config('session.table', 'sessions'),
            $lifetime
        );
        $sid = 'expired_sess_'.uniqid();
        $handler->write($sid, serialize(['_token' => 'abc']));
        \Illuminate\Support\Facades\DB::table(config('session.table', 'sessions'))
            ->where('id', $sid)
            ->update(['last_activity' => now()->subMinutes($lifetime + 1)->getTimestamp()]);
        $this->assertSame('', $handler->read($sid));
    }

    public function test_TC_SEC_011(): void
    {
        $farmer = $this->farmer();
        $this->get('/login');
        $beforeId = session()->getId();
        $this->post('/login', ['email' => $farmer->email, 'password' => 'ValidPass2026!'])->assertRedirect();
        $this->assertNotSame($beforeId, session()->getId());
    }

    public function test_TC_SEC_012(): void
    {
        $farmer = $this->farmer();
        $this->assertNotSame('ValidPass2026!', $farmer->fresh()->password);
        $this->assertTrue(Hash::check('ValidPass2026!', $farmer->fresh()->password));
    }

    public function test_TC_SEC_013(): void
    {
        $resp = $this->actingAs($this->farmer())->get(route('farmer.dashboard'))->assertOk();
        $resp->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $resp->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertNotNull($resp->headers->get('Content-Security-Policy'));
    }

    public function test_TC_SEC_015(): void
    {
        $fakePhp = UploadedFile::fake()->createWithContent('shell.jpg', '<?php system($_GET["c"]); ?>');
        $this->actingAs($this->farmer())->from(route('profile.edit'))
            ->post(route('profile.photo.update'), ['photo' => $fakePhp])
            ->assertSessionHasErrors('photo');
    }

    public function test_TC_SEC_016(): void
    {
        $r = $this->get('/storage/');
        $this->assertTrue(in_array($r->getStatusCode(), [403, 404], true));
    }

    public function test_TC_SEC_018(): void
    {
        $mao = $this->mao();
        $pending = User::factory()->farmer()->create(['status' => User::STATUS_PENDING, 'barangay' => 'Balibago']);
        $this->actingAs($mao)->post(route('mao.farmer-approvals.approve', $pending))->assertRedirect();
        $this->assertTrue(SystemLog::count() >= 1);
    }

    public function test_TC_SEC_019(): void
    {
        config(['app.debug' => false]);
        $r = $this->get('/non-existent-route-99999');
        $r->assertNotFound();
        $this->assertStringNotContainsString('APP_KEY', $r->getContent());
    }

    public function test_TC_SEC_020(): void
    {
        $this->getJson('/api/weather/lian-barangays')->assertOk();
        $this->getJson('/api/lian/risk-map')->assertOk();
    }

    public function test_TC_SEC_021(): void
    {
        $this->getJson('/api/heat-map?layer=weather_risk&period=week')->assertUnauthorized()->assertJsonStructure(['message']);
    }

    public function test_TC_SEC_022(): void
    {
        $farmer = $this->farmer();
        $this->postJson('/api/mobile/login', ['email' => $farmer->email, 'password' => 'Wrong!'])->assertStatus(422)->assertJsonMissingPath('token');
        // Token on success (Sanctum, owner decision 2026-12-06); the full set is in tests/Feature/Sqa20261206/MobileTokenAuthTest.
        $token = $this->postJson('/api/mobile/login', ['email' => $farmer->email, 'password' => 'ValidPass2026!'])->assertOk()->assertJsonPath('token_type', 'Bearer')->json('token');
        $this->assertNotEmpty($token);
        $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/mobile/me')->assertOk()->assertJsonPath('user.id', $farmer->id);
    }

    public function test_TC_SEC_023(): void
    {
        $this->postJson('/api/mobile/register', [
            'name' => 'Test',
            'email' => 'mob@test.local',
            'password' => 'ValidPass2026!',
            'password_confirmation' => 'ValidPass2026!',
            'barangay' => 'Makati',
            'farm_type' => 'Upland',
        ])->assertUnprocessable();
    }

    public function test_TC_SEC_024(): void
    {
        $farmer = $this->farmer();
        $hit429 = false;
        for ($i = 0; $i < 10; $i++) {
            $r = $this->postJson('/login', ['email' => $farmer->email, 'password' => 'Wrong!']);
            if ($r->getStatusCode() === 429) {
                $hit429 = true;
                break;
            }
        }
        $this->assertTrue($hit429);
    }

    public function test_ten_different_users_login_from_same_ip_not_blocked(): void
    {
        for ($i = 1; $i <= 10; $i++) {
            $user = User::factory()->farmer()->create([
                'email' => "uat_same_ip_{$i}@test.local",
                'password' => Hash::make('ValidPass2026!'),
                'status' => User::STATUS_APPROVED,
                'barangay' => 'Balibago',
                'privacy_agreed_at' => now(),
            ]);

            $this->post('/login', [
                'email' => $user->email,
                'password' => 'ValidPass2026!',
            ])->assertRedirect(route('farmer.dashboard'));
            $this->assertAuthenticatedAs($user);
            $this->post('/logout');
        }
    }

    public function test_TC_SEC_025(): void
    {
        $farmer = $this->farmer();
        $farmer->forceFill(['status' => User::STATUS_DELETED, 'deleted_at' => now()])->save();
        $this->actingAs($farmer)->get(route('farmer.dashboard'))->assertRedirect('/login');
    }

    public function test_TC_SEC_026(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $mao = $this->mao();
        $this->farmer();
        $r = $this->actingAs($mao)->post(route('reports.generate'), ['report_type' => 'seasonal_production'])->assertRedirect();
        $loc = (string) $r->headers->get('Location');
        $id = preg_match('/\/(\d+)(?:\?|$)/', $loc, $m) ? (int) $m[1] : (int) (Report::latest('id')->value('id') ?? 1);
        $csv = $this->actingAs($mao)->get(route('reports.export', ['report' => $id]))->assertOk()->streamedContent();
        $this->assertStringNotContainsString('$2y$', $csv);
    }

    public function test_TC_SEC_027(): void
    {
        $staff = User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE, 'is_mao_head' => false, 'privacy_agreed_at' => now()]);
        $farmer = $this->farmer();
        $this->actingAs($staff)->get(route('users.index'))->assertForbidden();
        $this->actingAs($staff)->post(route('mao.personnel.store'), ['name' => 'X', 'email' => 'x@test.local', 'position' => 'Tech', 'station_type' => User::STATION_TYPES[0]])->assertForbidden();
        $this->actingAs($staff)->post(route('users.reset-password', $farmer))->assertForbidden();
    }

    public function test_TC_SEC_028(): void
    {
        $chair = $this->farmer();
        $org = \App\Models\FarmerOrganization::create(['name' => 'Balibago Assoc', 'barangay' => 'Balibago', 'farm_type' => 'Irrigated']);
        \App\Models\AssociationChairmanAssignment::create(['farmer_organization_id' => $org->id, 'user_id' => $chair->id, 'status' => 'active']);
        foreach (['/mao/dashboard', '/mao/farmer-approvals', '/mao/alerts', '/mao/personnel', '/mao/activity-log', '/reports', '/users'] as $url) {
            $r = $this->actingAs($chair)->get($url);
            $this->assertTrue(in_array($r->getStatusCode(), [403, 302], true), "Chairman got {$r->getStatusCode()} on {$url}");
        }
    }

    public function test_TC_SEC_029(): void
    {
        $this->post('/farmer/farms', ['farm_name' => 'Guest Farm'])->assertRedirect('/login');
        $this->getJson('/api/heat-map?layer=weather_risk&period=week')->assertStatus(401);
        $this->assertDatabaseMissing('farms', ['farm_name' => 'Guest Farm']);
    }
}
