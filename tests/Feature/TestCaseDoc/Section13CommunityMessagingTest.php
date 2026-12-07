<?php

namespace Tests\Feature\TestCaseDoc;

use App\Models\Conversation;
use App\Models\ConversationMessage;
use App\Models\FeedPost;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Section13CommunityMessagingTest extends TestCase
{
    use RefreshDatabase;

    private function mao(): User
    {
        return User::factory()->maoPersonnel()->create(['name' => 'Maria MAO', 'status' => User::STATUS_ACTIVE, 'privacy_agreed_at' => now()]);
    }

    private function farmer(string $name = 'Pedro Farmer', string $barangay = 'Balibago'): User
    {
        return User::factory()->farmer()->create(['name' => $name, 'status' => User::STATUS_APPROVED, 'barangay' => $barangay, 'privacy_agreed_at' => now()]);
    }

    private function createPost(User $mao, array $overrides = []): FeedPost
    {
        $this->actingAs($mao)->post(route('community-feed.store'), array_merge([
            'title' => 'Rice Training',
            'body' => 'Join us for rice training.',
            'category' => 'Training',
            'visibility' => 'All Users',
        ], $overrides))->assertRedirect();

        return FeedPost::where('title', $overrides['title'] ?? 'Rice Training')->firstOrFail();
    }

    public function test_TC_FED_001(): void
    {
        $mao = $this->mao();
        $farmer = $this->farmer();
        $this->createPost($mao);
        $this->actingAs($farmer)->get(route('planting-advisories.index'))->assertOk()->assertSee('Rice Training');
    }

    public function test_TC_FED_002(): void
    {
        $mao = $this->mao();
        $farmer = $this->farmer();
        $this->createPost($mao, ['title' => 'Calendar Training', 'event_date' => now()->addDays(3)->toDateString(), 'show_on_calendar' => '1']);
        $this->actingAs($farmer)->get(route('calendar.index'))->assertOk()->assertSee('Calendar Training');
    }

    public function test_TC_FED_003(): void
    {
        Storage::fake('public');
        $mao = $this->mao();
        $post = $this->createPost($mao, [
            'title' => 'Attachment Post',
            'attachments' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->create('guide.pdf', 100, 'application/pdf')],
        ]);
        $this->assertNotEmpty($post->media);
    }

    public function test_TC_FED_004(): void
    {
        Storage::fake('public');
        $mao = $this->mao();
        $tooMany = array_map(fn ($i) => UploadedFile::fake()->image("img{$i}.jpg"), range(1, 7));
        $this->actingAs($mao)->from(route('community-feed.index'))->post(route('community-feed.store'), [
            'title' => 'T',
            'body' => 'B',
            'category' => 'training',
            'visibility' => 'all_farmers',
            'attachments' => $tooMany,
        ])->assertSessionHasErrors('attachments');
    }

    public function test_TC_FED_005(): void
    {
        Storage::fake('public');
        $mao = $this->mao();
        $tooBig = UploadedFile::fake()->create('big.pdf', 60 * 1024, 'application/pdf');   // a 60 MB file
        $before = \App\Models\FeedPost::count();
        $this->actingAs($mao)->from(route('community-feed.index'))->post(route('community-feed.store'), [
            'title' => 'T',
            'body' => 'B',
            'category' => 'training',
            'visibility' => 'all_farmers',
            'attachments' => [$tooBig],
        ])->assertSessionHasErrors(['attachments.0' => 'File is larger than 50 MB. Choose a smaller file and try again.']);
        $this->assertSame($before, \App\Models\FeedPost::count(), 'no post is created');
    }

    public function test_TC_FED_006(): void
    {
        Storage::fake('public');
        $mao = $this->mao();
        $this->actingAs($mao)->from(route('community-feed.index'))->post(route('community-feed.store'), [
            'title' => 'T',
            'body' => 'B',
            'category' => 'training',
            'visibility' => 'all_farmers',
            'attachments' => [UploadedFile::fake()->create('setup.exe', 100)],
        ])->assertSessionHasErrors('attachments.0');
    }

    public function test_TC_FED_007(): void
    {
        $mao = $this->mao();
        $this->actingAs($mao)->from(route('community-feed.index'))->post(route('community-feed.store'), ['title' => '', 'body' => ''])
            ->assertSessionHasErrors(['title', 'body']);
    }

    public function test_TC_FED_008(): void
    {
        $mao = $this->mao();
        $this->actingAs($mao)->from(route('community-feed.index'))->post(route('community-feed.store'), [
            'title' => 'T',
            'body' => 'B',
            'category' => 'Sale',
            'visibility' => 'all_farmers',
        ])->assertSessionHasErrors('category');
    }

    public function test_TC_FED_009(): void
    {
        $farmer = $this->farmer();
        // SQA 2026-12-05: a Rice Farmer's POST to the feed is refused with 403 (was a redirect to Announcements).
        $this->actingAs($farmer)->post(route('community-feed.store'), ['title' => 'X', 'body' => 'Y'])->assertForbidden();
        $this->assertDatabaseMissing('feed_posts', ['title' => 'X']);
    }

    public function test_TC_FED_020(): void
    {
        $mao = $this->mao();
        $farmer = $this->farmer();
        $post = $this->createPost($mao);
        // 2026-12-07 (TC-FED-013): farmers may now comment; reacting is still sent back to the Announcements.
        $r = $this->actingAs($farmer)->post(route('community-feed.reactions.store', $post), ['type' => 'Like'])->assertRedirect();
        $this->assertStringContainsString('/planting-advisories', (string) $r->headers->get('Location'));
        $this->assertDatabaseMissing('feed_reactions', ['user_id' => $farmer->id]);
    }

    public function test_TC_FED_010(): void
    {
        $mao = $this->mao();
        $post = $this->createPost($mao);
        $this->actingAs($mao)->patch(route('community-feed.update', $post), [
            'title' => 'Rice Training Updated',
            'body' => 'Join us for rice training.',
            'category' => 'Training',
            'visibility' => 'All Users',
        ])->assertRedirect();
        $this->assertSame('Rice Training Updated', $post->fresh()->title);
    }

    public function test_TC_FED_011(): void
    {
        $mao = $this->mao();
        $post = $this->createPost($mao);
        $this->actingAs($mao)->patch(route('community-feed.archive', $post))->assertRedirect();
        $this->assertNotNull($post->fresh()->archived_at);
    }

    public function test_TC_FED_012(): void
    {
        $mao = $this->mao();
        $post = $this->createPost($mao);
        $this->actingAs($mao)->delete(route('community-feed.destroy', $post))->assertRedirect();
        $this->assertDatabaseMissing('feed_posts', ['id' => $post->id]);
    }

    public function test_TC_FED_013(): void
    {
        $mao = $this->mao();
        $post = $this->createPost($mao);
        // 2026-12-07: TC-FED-013 is again "Rice Farmers comment on community posts" (reverses the 2026-12-06 option B);
        // MAO Staff comments keep working.
        $farmer = $this->farmer();
        $this->actingAs($farmer)->get(route('planting-advisories.index'))->assertOk()
            ->assertSee('action="'.route('community-feed.comments.store', $post).'"', false);
        $this->actingAs($farmer)->from(route('planting-advisories.index'))->post(route('community-feed.comments.store', $post), ['body' => 'Kailan po ito?'])
            ->assertRedirect(route('planting-advisories.index').'#announcement-'.$post->id)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('feed_comments', ['feed_post_id' => $post->id, 'user_id' => $farmer->id, 'body' => 'Kailan po ito?']);
        $this->actingAs($farmer)->post(route('community-feed.comments.store', $post), ['body' => ''])->assertSessionHasErrors('body');
        $this->actingAs($farmer)->post(route('community-feed.comments.store', $post), ['body' => str_repeat('x', 2001)])->assertSessionHasErrors('body');

        $this->actingAs($mao)->from(route('mao.planner.index'))->post(route('community-feed.comments.store', $post), ['body' => 'Salamat po'])
            ->assertRedirect(route('mao.planner.index'))->assertSessionHas('success', 'Comment added.');
        $this->assertDatabaseHas('feed_comments', ['feed_post_id' => $post->id, 'user_id' => $mao->id, 'body' => 'Salamat po']);

        // Shown under the post on the MAO page, with the commenter's name, for the author and for other MAO Staff.
        $other = User::factory()->maoPersonnel()->create(['name' => 'Jose MAO', 'status' => User::STATUS_ACTIVE, 'privacy_agreed_at' => now()]);
        foreach ([$mao, $other] as $reader) {
            $this->actingAs($reader)->get(route('mao.planner.index'))->assertOk()
                ->assertSeeInOrder(['Rice Training', 'Join us for rice training.', 'Maria MAO', 'Salamat po'], false);
        }
    }

    public function test_TC_FED_014(): void
    {
        $mao = $this->mao();
        $post = $this->createPost($mao);
        $this->actingAs($mao)->from(route('community-feed.index'))->post(route('community-feed.comments.store', $post), ['body' => ''])
            ->assertSessionHasErrors('body');
    }

    public function test_TC_FED_015(): void
    {
        $mao = $this->mao();
        $post = $this->createPost($mao);
        $this->actingAs($mao)->from(route('community-feed.index'))->post(route('community-feed.comments.store', $post), ['body' => str_repeat('c', 2001)])
            ->assertSessionHasErrors('body');
    }

    public function test_TC_FED_016(): void
    {
        $mao = $this->mao();
        $post = $this->createPost($mao);
        $this->actingAs($mao)->patch(route('community-feed.archive', $post))->assertRedirect();
        $this->actingAs($mao)->post(route('community-feed.comments.store', $post), ['body' => 'After archive'])->assertForbidden();
    }

    public function test_TC_FED_017(): void
    {
        $mao = $this->mao();
        $post = $this->createPost($mao);
        $this->actingAs($mao)->post(route('community-feed.reactions.store', $post), ['type' => 'Helpful'])->assertRedirect();
        $this->assertDatabaseHas('feed_reactions', ['feed_post_id' => $post->id, 'user_id' => $mao->id]);
    }

    public function test_TC_FED_018(): void
    {
        $mao = $this->mao();
        $post = $this->createPost($mao);
        $this->actingAs($mao)->from(route('community-feed.index'))->post(route('community-feed.reactions.store', $post), ['type' => 'Angry'])
            ->assertSessionHasErrors('type');
    }

    public function test_TC_FED_019(): void
    {
        $mao = $this->mao();
        $farmer = $this->farmer();
        $this->createPost($mao, ['title' => 'All Users Notice', 'visibility' => 'All Users']);
        $this->actingAs($mao)->get(route('mao.planner.index'))->assertOk()->assertSee('All Users Notice');
        $this->actingAs($farmer)->get(route('planting-advisories.index'))->assertOk()->assertSee('All Users Notice');
    }

    public function test_TC_MSG_001(): void
    {
        $mao = $this->mao();
        $farmer = $this->farmer();
        $this->actingAs($farmer)->post(route('messages.store'), ['recipient_id' => $mao->id, 'body' => 'Hello MAO'])->assertRedirect();
        $this->assertDatabaseCount('conversations', 1);
    }

    public function test_TC_MSG_002(): void
    {
        $mao = $this->mao();
        $farmer = $this->farmer();
        $this->actingAs($farmer)->post(route('messages.store'), ['recipient_id' => $mao->id, 'body' => 'Hello MAO'])->assertRedirect();
        $conv = Conversation::firstOrFail();
        $this->actingAs($mao)->post(route('messages.reply', $conv), ['body' => 'Hello Farmer'])->assertRedirect();
        $this->assertDatabaseHas('conversation_messages', ['conversation_id' => $conv->id, 'body' => 'Hello Farmer']);
    }

    public function test_TC_MSG_003(): void
    {
        Storage::fake('public');
        $mao = $this->mao();
        $farmer = $this->farmer();
        $this->actingAs($farmer)->post(route('messages.store'), ['recipient_id' => $mao->id, 'body' => 'Start'])->assertRedirect();
        $conv = Conversation::firstOrFail();
        $this->actingAs($farmer)->post(route('messages.reply', $conv), ['attachment' => UploadedFile::fake()->image('leaf.jpg')])->assertRedirect();
    }

    public function test_TC_MSG_004(): void
    {
        $mao = $this->mao();
        $farmer = $this->farmer();
        $this->actingAs($farmer)->from(route('messages.index'))->post(route('messages.store'), ['recipient_id' => $mao->id, 'body' => ''])
            ->assertSessionHasErrors();
    }

    public function test_TC_MSG_005(): void
    {
        $mao = $this->mao();
        $farmer = $this->farmer();
        $this->actingAs($farmer)->from(route('messages.index'))->post(route('messages.store'), ['recipient_id' => $mao->id, 'body' => str_repeat('m', 5001)])
            ->assertSessionHasErrors('body');
    }

    public function test_TC_MSG_006(): void
    {
        $farmer = $this->farmer();
        $this->actingAs($farmer)->post(route('messages.store'), ['recipient_id' => $farmer->id, 'body' => 'Hi'])->assertForbidden();
    }

    public function test_TC_MSG_007(): void
    {
        $farmer = $this->farmer();
        $pending = User::factory()->farmer()->create(['status' => User::STATUS_PENDING]);
        $this->actingAs($farmer)->post(route('messages.store'), ['recipient_id' => $pending->id, 'body' => 'Hi'])->assertForbidden();
    }

    public function test_TC_MSG_008(): void
    {
        $mao = $this->mao();
        $farmer = $this->farmer();
        $other = $this->farmer('Other Farmer');
        $this->actingAs($farmer)->post(route('messages.store'), ['recipient_id' => $mao->id, 'body' => 'Hello MAO'])->assertRedirect();
        $conv = Conversation::firstOrFail();
        $this->actingAs($other)->get(route('messages.show', $conv))->assertForbidden();
    }

    public function test_TC_MSG_010(): void
    {
        $mao = $this->mao();
        $farmer = $this->farmer();
        $this->actingAs($farmer)->post(route('messages.store'), ['recipient_id' => $mao->id, 'body' => 'Delete me'])->assertRedirect();
        $conv = Conversation::firstOrFail();
        $msg = ConversationMessage::where('sender_id', $farmer->id)->firstOrFail();
        $this->actingAs($farmer)->delete(route('messages.destroy-message', [$conv, $msg]))->assertRedirect();
    }

    public function test_TC_MSG_011(): void
    {
        $mao = $this->mao();
        $farmer = $this->farmer();
        $this->actingAs($farmer)->post(route('messages.store'), ['recipient_id' => $mao->id, 'body' => 'Mine'])->assertRedirect();
        $conv = Conversation::firstOrFail();
        $msg = ConversationMessage::where('sender_id', $farmer->id)->firstOrFail();
        $this->actingAs($mao)->delete(route('messages.destroy-message', [$conv, $msg]))->assertForbidden();
    }

    public function test_TC_MSG_012(): void
    {
        $this->mao();
        $farmer = $this->farmer();
        $this->actingAs($farmer)->getJson(route('messages.search', ['q' => 'Maria']))->assertOk();
    }

    public function test_TC_MSG_013(): void
    {
        $mao = $this->mao();
        $farmer = $this->farmer();
        $this->actingAs($farmer)->post(route('messages.store'), ['recipient_id' => $mao->id, 'body' => 'Once'])->assertRedirect();
        $this->assertSame(1, ConversationMessage::count());
    }

    public function test_TC_MSG_014(): void
    {
        Storage::fake('public');
        $mao = $this->mao();
        $farmer = $this->farmer();
        $other = $this->farmer('Other Farmer');
        $this->actingAs($farmer)->post(route('messages.store'), ['recipient_id' => $mao->id, 'body' => 'File'])->assertRedirect();
        $conv = Conversation::firstOrFail();
        $this->actingAs($farmer)->post(route('messages.reply', $conv), ['attachment' => UploadedFile::fake()->image('leaf.jpg')])->assertRedirect();
        $msg = ConversationMessage::whereNotNull('attachment_path')->firstOrFail();
        $this->actingAs($other)->get(route('messages.attachment', [$conv, $msg]))->assertForbidden();
    }

    public function test_TC_NTF_001(): void
    {
        $mao = $this->mao();
        $f1 = $this->farmer('F1');
        $this->actingAs($mao)->post(route('notifications.store'), [
            'recipient_scope' => 'all',
            'title' => 'All Notice',
            'message' => 'Body',
            'type' => 'Announcement',
        ])->assertRedirect();
        $this->assertTrue(Notification::where('user_id', $f1->id)->exists());
    }

    public function test_TC_NTF_002(): void
    {
        $mao = $this->mao();
        $f1 = $this->farmer('F1');
        $this->actingAs($mao)->post(route('notifications.store'), [
            'recipient_scope' => 'farmers',
            'title' => 'Farmers Notice',
            'message' => 'Body',
            'type' => 'Announcement',
        ])->assertRedirect();
        $this->assertTrue(Notification::where('user_id', $f1->id)->exists());
    }

    public function test_TC_NTF_003(): void
    {
        $mao = $this->mao();
        $farmer = $this->farmer();
        $other = $this->farmer('Other');
        $this->actingAs($mao)->post(route('notifications.store'), [
            'recipient_scope' => 'specific',
            'user_id' => $farmer->id,
            'title' => 'Direct Notice',
            'message' => 'Please check your farm.',
            'type' => 'Announcement',
        ])->assertRedirect();
        $this->assertTrue(Notification::where('user_id', $farmer->id)->exists());
        $this->assertFalse(Notification::where('user_id', $other->id)->exists());
    }

    public function test_TC_NTF_004(): void
    {
        $mao = $this->mao();
        $this->actingAs($mao)->from(route('notifications.index'))->post(route('notifications.store'), [
            'recipient_scope' => 'specific',
            'user_id' => '',
            'title' => 'Direct Notice',
            'message' => 'Body',
            'type' => 'Announcement',
        ])->assertSessionHasErrors('user_id');
    }

    public function test_TC_NTF_005(): void
    {
        $mao = $this->mao();
        $this->actingAs($mao)->from(route('notifications.index'))->post(route('notifications.store'), [
            'recipient_scope' => 'all',
            'title' => 'Bad Type',
            'message' => 'Body',
            'type' => 'InvalidType',
        ])->assertSessionHasErrors('type');
    }

    public function test_TC_NTF_006(): void
    {
        $mao = $this->mao();
        $farmer = $this->farmer();
        for ($i = 0; $i < 3; $i++) {
            Notification::create(['user_id' => $farmer->id, 'title' => "N{$i}", 'message' => 'M', 'type' => 'Announcement', 'is_read' => false]);
        }
        $this->actingAs($farmer)->get(route('farmer.dashboard'))->assertOk()->assertSee('3');
    }

    public function test_TC_NTF_007(): void
    {
        $farmer = $this->farmer();
        $ntf = Notification::create(['user_id' => $farmer->id, 'title' => 'N1', 'message' => 'M', 'type' => 'Announcement', 'is_read' => false]);
        $this->actingAs($farmer)->patch(route('notifications.mark-read', $ntf))->assertRedirect();
        $this->assertTrue((bool) $ntf->fresh()->is_read);
    }

    public function test_TC_NTF_008(): void
    {
        $farmer = $this->farmer();
        Notification::create(['user_id' => $farmer->id, 'title' => 'N1', 'message' => 'M', 'type' => 'Announcement', 'is_read' => false]);
        Notification::create(['user_id' => $farmer->id, 'title' => 'N2', 'message' => 'M', 'type' => 'Announcement', 'is_read' => false]);
        $this->actingAs($farmer)->post(route('notifications.mark-all-read'))->assertRedirect();
        $this->assertSame(0, Notification::where('user_id', $farmer->id)->where('is_read', false)->count());
    }

    public function test_TC_NTF_010(): void
    {
        $farmer = $this->farmer();
        Notification::create(['user_id' => $farmer->id, 'title' => 'Offline Notice', 'message' => 'M', 'type' => 'Announcement', 'is_read' => false]);
        $this->actingAs($farmer)->get(route('notifications.index'))->assertOk()->assertSee('Offline Notice');
    }

    public function test_TC_NTF_011(): void
    {
        $farmer = $this->farmer();
        $other = $this->farmer('Other');
        $ntf = Notification::create(['user_id' => $farmer->id, 'title' => 'Private', 'message' => 'M', 'type' => 'Announcement', 'is_read' => false]);
        $r = $this->actingAs($other)->patch(route('notifications.mark-read', $ntf));
        $this->assertTrue(in_array($r->getStatusCode(), [403, 404], true));
    }

    public function test_TC_NTF_012(): void
    {
        $this->actingAs($this->farmer())->post(route('notifications.store'), ['title' => 'X'])->assertForbidden();
    }

    public function test_TC_CNT_001(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $this->mao();
        $this->post(route('contact.send'), [
            'name' => 'Juan',
            'email' => 'juan@test.local',
            'role' => 'Rice Farmer',
            'message' => 'Need help with rice seeds.',
        ])->assertOk();
    }

    public function test_TC_CNT_002(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $this->from('/')->post(route('contact.send'), [
            'name' => 'Juan',
            'email' => 'juan@test.local',
            'role' => 'Rice Farmer',
            'message' => 'Hi',
        ])->assertSessionHasErrors('message');
    }

    public function test_TC_CNT_003(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $this->from('/')->post(route('contact.send'), [
            'name' => 'Juan',
            'email' => 'juan@test.local',
            'role' => 'Rice Farmer',
            'message' => str_repeat('a', 2001),
        ])->assertSessionHasErrors('message');
    }

    public function test_TC_CNT_004(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $this->from('/')->post(route('contact.send'), [
            'name' => 'Juan',
            'email' => 'juan@',
            'role' => 'Rice Farmer',
            'message' => 'Hello there',
        ])->assertSessionHasErrors('email');
    }

    public function test_TC_CNT_005(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $this->from('/')->post(route('contact.send'), [
            'name' => 'Bot',
            'email' => 'bot@test.local',
            'role' => 'Rice Farmer',
            'message' => 'Spam message',
            'website' => 'http://spam.example',
        ])->assertSessionHasErrors('website');
    }
}
