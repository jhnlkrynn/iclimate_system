<?php

namespace Tests\Feature\Sqa20261205;

use App\Events\DashboardChanged;
use App\Events\MessageCreated;
use App\Events\NotificationChanged;
use App\Models\FeedPost;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * A farmer's post to the feed is refused (403), and the server side of live messages and notifications. The browser half (an open
 * page updates without reload) is tests/Browser/realtime-live.spec.mjs, run with PLAYWRIGHT_REVERB=1.
 */
class FeedMessagingNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private function farmer(): User
    {
        return User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'barangay' => 'Cumba', 'privacy_agreed_at' => now()]);
    }

    private function mao(): User
    {
        return User::factory()->maoPersonnel()->create(['status' => User::STATUS_ACTIVE, 'privacy_agreed_at' => now()]);
    }

    public function test_TC_FED_009_a_rice_farmer_post_to_the_feed_is_forbidden(): void
    {
        $farmer = $this->farmer();
        $this->actingAs($farmer)->post(route('community-feed.store'), ['title' => 'Farmer post', 'body' => 'Hello', 'category' => 'Update'])->assertStatus(403);
        $this->actingAs($farmer)->postJson(route('community-feed.store'), ['title' => 'Farmer post', 'body' => 'Hello', 'category' => 'Update'])->assertStatus(403);
        $this->assertSame(0, FeedPost::query()->count());

        // MAO staff still post, and farmers still only read the feed as Announcements.
        $this->actingAs($this->mao())->post(route('community-feed.store'), ['title' => 'MAO post', 'body' => 'Seeds on Friday.', 'category' => 'Announcement', 'visibility' => 'All Farmers'])->assertRedirect();
        $this->assertSame(1, FeedPost::query()->count());
        $this->actingAs($farmer)->get(route('community-feed.index'))->assertRedirect(route('planting-advisories.index').'#announcements');
    }

    public function test_TC_MSG_001_a_new_farmer_message_is_broadcast_to_the_conversation_and_to_the_mao_own_channel(): void
    {
        Event::fake([MessageCreated::class, DashboardChanged::class]);
        $farmer = $this->farmer();
        $mao = $this->mao();

        $this->actingAs($farmer)->post(route('messages.store'), ['recipient_id' => $mao->id, 'body' => 'Magandang araw po'])->assertRedirect();

        Event::assertDispatched(MessageCreated::class, function (MessageCreated $event) {
            $channels = collect($event->broadcastOn())->map->name->all();

            return $event->message->body === 'Magandang araw po' && $channels === ['private-conversation.'.$event->message->conversation_id]
                && $event->broadcastWith()['message']['body'] === 'Magandang araw po';
        });
        // The MAO's conversation list (not subscribed to a conversation it has not opened) gets a signal on its own channel.
        Event::assertDispatched(DashboardChanged::class, fn (DashboardChanged $event) => $event->areas === ['messages'] && $event->recipientIds === [$mao->id]
            && collect($event->broadcastOn())->map->name->contains('private-user.'.$mao->id));
    }

    public function test_TC_NTF_009_a_sent_notification_is_broadcast_to_the_recipient_with_its_title(): void
    {
        Event::fake([NotificationChanged::class]);
        $farmer = $this->farmer();

        $this->actingAs($this->mao())->post(route('notifications.store'), [
            'recipient_scope' => 'specific', 'user_id' => $farmer->id, 'title' => 'Seed distribution', 'message' => 'Friday at the MAO.', 'type' => 'Announcement', 'category' => 'general',
        ])->assertRedirect();

        Event::assertDispatched(NotificationChanged::class, function (NotificationChanged $event) use ($farmer) {
            $payload = $event->broadcastWith();

            return $event->recipientId === $farmer->id && $event->action === 'created'
                && collect($event->broadcastOn())->map->name->all() === ['private-user.'.$farmer->id]
                && $payload['notification']['title'] === 'Seed distribution' && $payload['unread'] === 1;
        });
        $this->assertSame(1, Notification::query()->where('user_id', $farmer->id)->count());
    }

    public function test_every_live_listener_waits_for_echo_instead_of_giving_up(): void
    {
        // Echo is created after two dynamic imports (resources/js/bootstrap.js); a listener that ran first used to find
        // window.Echo null and never subscribed (why live messages and notifications did not reach an open page).
        $bootstrap = file_get_contents(resource_path('js/bootstrap.js'));
        $this->assertStringContainsString('window.iClimateWhenEcho = ', $bootstrap);
        $this->assertStringContainsString('resolveEcho(window.Echo);', $bootstrap);

        $files = ['js/notifications-popup.js', 'js/dashboard-realtime.js', 'js/farm-realtime.js', 'js/prediction-realtime.js', 'js/barangay-risk-map.js', 'views/messages/index.blade.php'];
        foreach ($files as $file) {
            $source = file_get_contents(resource_path($file));
            $this->assertStringContainsString('iClimateWhenEcho', $source, $file);
            $this->assertDoesNotMatchRegularExpression('/if \(!window\.Echo[^)]*\) return;/', $source, $file.' gives up when Echo is not created yet');
        }
        $this->assertStringContainsString('showLivePopup', file_get_contents(resource_path('js/notifications-popup.js')));
    }
}
