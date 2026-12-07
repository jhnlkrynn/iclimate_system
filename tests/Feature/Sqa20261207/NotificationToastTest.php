<?php

namespace Tests\Feature\Sqa20261207;

use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * TC-NTF-009 (2026-12-07): a notification that arrives while a page is open pops up as a toast without a reload.
 * Instantly through Reverb; when the live connection is down (or a push was lost), the bell's check finds it and shows
 * the same toast, once. Live runs: Reverb off → 6.5 s (10 s check), Reverb on → 0.04 s (see the case report).
 */
class NotificationToastTest extends TestCase
{
    use RefreshDatabase;

    private function farmer(): User
    {
        return User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'privacy_agreed_at' => now()]);
    }

    public function test_the_bell_carries_the_time_the_page_was_made(): void
    {
        Carbon::setTestNow('2026-12-07 10:15:00');
        $html = (string) $this->actingAs($this->farmer())->get(route('farmer.dashboard'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/data-ic-notifications[^>]*data-page-time="2026-12-07T10:15:00[+-]\d\d:\d\d"/s', $html);
        Carbon::setTestNow();
    }

    public function test_the_check_returns_the_newest_unread_notifications_the_toast_needs(): void
    {
        $farmer = $this->farmer();
        Notification::query()->create(['user_id' => $farmer->id, 'title' => 'Old, read', 'message' => 'x', 'type' => 'Announcement', 'is_read' => true]);
        foreach (range(1, 6) as $i) {
            Notification::query()->create(['user_id' => $farmer->id, 'title' => "Unread {$i}", 'message' => 'Friday at the MAO.', 'type' => 'Announcement', 'is_read' => false,
                'created_at' => now()->addSeconds($i), 'updated_at' => now()->addSeconds($i)]);
        }

        $data = $this->actingAs($farmer)->getJson(route('notifications.feed', ['filter' => 'unread', 'per_page' => 5]))->assertOk()->json();

        $this->assertSame(6, $data['unread'], 'the badge count is all unread, not just this page');
        $this->assertCount(5, $data['items']);
        $this->assertSame('Unread 6', $data['items'][0]['title'], 'newest first');
        foreach ($data['items'] as $item) {
            $this->assertFalse($item['is_read']);
            $this->assertNotEmpty($item['id']);
            $this->assertNotEmpty($item['created_at']);
            $this->assertSame('Friday at the MAO.', $item['message']);
        }
    }

    public function test_the_script_shows_the_toast_from_the_push_and_from_the_check_once(): void
    {
        $js = (string) file_get_contents(resource_path('js/notifications-popup.js'));

        // Push (Reverb): unchanged.
        $this->assertStringContainsString("else if (payload.action === 'created' && payload.notification) showLivePopup(payload.notification);", $js);
        // Check: anything unread, newer than the page, not yet shown.
        $this->assertStringContainsString("let toastSince = Date.parse(bells[0]?.dataset.pageTime || '') || Date.now();", $js);
        $this->assertStringContainsString('if (!modalEl()?.classList.contains(\'show\')) toastNewArrivals(data.items || []);', $js);
        $this->assertStringContainsString("!note.is_read && !toasted.has(String(note.id)) && Date.parse(note.created_at || '') >= toastSince", $js);
        $this->assertStringContainsString("url.searchParams.set('filter', 'unread');", $js);
        // Once per notification, whichever finds it first.
        $this->assertStringContainsString('if (toasted.has(String(note.id))) return;', $js);
        // 10 s while the live connection is down; a 60 s safety check while it is up.
        $this->assertStringContainsString("window.iClimateRealtime?.state !== 'connected') void syncAuthoritative({ refreshOpen: true });\n        }, 10000);", $js);
        $this->assertStringContainsString("window.iClimateRealtime?.state === 'connected') void syncAuthoritative();\n    }, 60000);", $js);
        // The toast is announced and closes itself.
        $this->assertStringContainsString("stack.setAttribute('aria-live', 'polite');", $js);
        $this->assertStringContainsString('window.setTimeout(dismiss, 9000);', $js);
    }

    public function test_the_services_script_runs_reverb_when_broadcasting_uses_it(): void
    {
        $ps = (string) file_get_contents(base_path('scripts/iclimate-services.ps1'));

        $this->assertStringContainsString("if ((Get-EnvSetting 'BROADCAST_CONNECTION' 'log').ToLower() -eq 'reverb') {", $ps);
        $this->assertStringContainsString('artisan reverb:start --host=$ReverbHost --port=$ReverbPort', $ps);
    }
}
