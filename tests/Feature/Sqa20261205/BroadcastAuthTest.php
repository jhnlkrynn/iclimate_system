<?php

namespace Tests\Feature\Sqa20261205;

use App\Models\User;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TC-SEC-017: a farmer cannot subscribe to another user's private channel. Checked with the Reverb broadcaster the
 * deployed site uses (the test suite and the browser-test server default to the "null" broadcaster, which approves
 * every channel because it never broadcasts).
 */
class BroadcastAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test-app',
        ]);
        app()->forgetInstance(BroadcastManager::class);
        app(BroadcastManager::class)->purge();
        require base_path('routes/channels.php');
    }

    private function farmer(): User
    {
        return User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'privacy_agreed_at' => now()]);
    }

    public function test_TC_SEC_017_another_users_private_channel_is_refused(): void
    {
        $farmer = $this->farmer();
        $other = $this->farmer();

        $this->actingAs($farmer)->postJson('/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => 'private-user.'.$other->id])->assertForbidden();
        $this->actingAs($farmer)->postJson('/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => 'private-App.Models.User.999999'])->assertForbidden();
    }

    public function test_TC_SEC_017_own_private_channel_is_allowed(): void
    {
        $farmer = $this->farmer();

        $this->actingAs($farmer)->postJson('/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => 'private-user.'.$farmer->id])
            ->assertOk()->assertJsonStructure(['auth']);
    }
}
