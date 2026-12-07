<?php

namespace Tests\Feature\Sqa20261207;

use App\Models\FeedComment;
use App\Models\FeedPost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TC-FED-013 (2026-12-07): Rice Farmers comment on community posts from the Announcements on the Advisories page.
 * Same rules as MAO comments: not blank, at most 2000 characters, never on an archived post. This reverses the
 * 2026-12-06 decision that farmers were read-only; reactions, posting, editing, archiving and deleting stay with MAO.
 */
class FarmerAnnouncementCommentsTest extends TestCase
{
    use RefreshDatabase;

    private function farmer(array $attributes = []): User
    {
        return User::factory()->farmer()->create(array_merge(['name' => 'Juan Magsasaka', 'status' => User::STATUS_APPROVED, 'privacy_agreed_at' => now()], $attributes));
    }

    private function mao(): User
    {
        return User::factory()->maoPersonnel()->create(['name' => 'Maria MAO', 'status' => User::STATUS_ACTIVE, 'privacy_agreed_at' => now()]);
    }

    private function feedPost(User $mao, array $attributes = []): FeedPost
    {
        return FeedPost::query()->create(array_merge(['user_id' => $mao->id, 'title' => 'Seed distribution on Friday', 'body' => 'Bring your RSBSA ID.',
            'category' => 'Activity', 'visibility' => 'All Farmers'], $attributes));
    }

    public function test_the_farmer_announcement_has_a_comment_box(): void
    {
        $post = $this->feedPost($this->mao());
        $farmer = $this->farmer();

        $html = (string) $this->actingAs($farmer)->get(route('planting-advisories.index'))->assertOk()->getContent();

        $this->assertStringContainsString('id="announcement-'.$post->id.'"', $html);
        $this->assertStringContainsString('action="'.route('community-feed.comments.store', $post).'"', $html);
        $this->assertMatchesRegularExpression('/<textarea id="annComment'.$post->id.'" name="body" rows="2" maxlength="2000" required/', $html);
        $this->assertStringContainsString('Post comment', $html);
        $this->assertStringContainsString('No comments yet', $html);
        // Still no reactions for farmers.
        $this->assertStringNotContainsString('community-feed/'.$post->id.'/reactions', $html);
    }

    public function test_a_farmer_comment_is_saved_and_shown_under_the_post_to_farmers_and_mao(): void
    {
        $mao = $this->mao();
        $post = $this->feedPost($mao);
        $farmer = $this->farmer();
        // The page is cached for a minute: viewing it first proves a new comment still shows straight away.
        $this->actingAs($farmer)->get(route('planting-advisories.index'))->assertOk()->assertSee('No comments yet');

        $this->actingAs($farmer)->from(route('planting-advisories.index'))
            ->post(route('community-feed.comments.store', $post), ['body' => 'Pwede po bang isama ang kapitbahay?', 'comment_post_id' => $post->id])
            ->assertRedirect(route('planting-advisories.index').'#announcement-'.$post->id)
            ->assertSessionHas('success', 'Your comment was posted.');

        $this->assertDatabaseHas('feed_comments', ['feed_post_id' => $post->id, 'user_id' => $farmer->id, 'body' => 'Pwede po bang isama ang kapitbahay?']);
        $this->actingAs($farmer)->get(route('planting-advisories.index'))->assertOk()
            ->assertSeeInOrder(['1 comment', 'Juan Magsasaka', 'Pwede po bang isama ang kapitbahay?'], false);

        // Another farmer sees it under the post, with the name; MAO sees it on the planner and replies.
        $this->actingAs($this->farmer(['name' => 'Pedro Farmer']))->get(route('planting-advisories.index'))->assertOk()
            ->assertSeeInOrder(['Seed distribution on Friday', '1 comment', 'Juan Magsasaka', 'Pwede po bang isama ang kapitbahay?', 'Post comment'], false);
        $this->actingAs($mao)->get(route('mao.planner.index'))->assertOk()
            ->assertSeeInOrder(['Seed distribution on Friday', 'Juan Magsasaka', 'Pwede po bang isama ang kapitbahay?'], false);

        $this->actingAs($mao)->from(route('mao.planner.index'))->post(route('community-feed.comments.store', $post), ['body' => 'Opo, puwede.'])
            ->assertRedirect(route('mao.planner.index'))->assertSessionHas('success', 'Comment added.');
        $this->actingAs($farmer)->get(route('planting-advisories.index'))->assertOk()
            ->assertSeeInOrder(['2 comments', 'Juan Magsasaka', 'Pwede po bang isama', 'Maria MAO', 'MAO', 'Opo, puwede.'], false);
    }

    public function test_blank_and_over_2000_characters_are_refused_with_the_message_under_that_post(): void
    {
        $post = $this->feedPost($this->mao());
        $farmer = $this->farmer();

        foreach (['', '   '] as $blank) {
            $this->actingAs($farmer)->from(route('planting-advisories.index'))
                ->post(route('community-feed.comments.store', $post), ['body' => $blank, 'comment_post_id' => $post->id])
                ->assertRedirect(route('planting-advisories.index'))
                ->assertSessionHasErrors(['body' => 'Write your comment first.']);
        }

        $this->actingAs($farmer)->from(route('planting-advisories.index'))
            ->post(route('community-feed.comments.store', $post), ['body' => str_repeat('a', 2001), 'comment_post_id' => $post->id])
            ->assertSessionHasErrors(['body' => 'A comment can have up to 2000 characters.']);
        $this->assertSame(0, FeedComment::query()->count());

        // Exactly 2000 is fine.
        $this->actingAs($farmer)->post(route('community-feed.comments.store', $post), ['body' => str_repeat('a', 2000)])->assertSessionHasNoErrors();
        $this->assertSame(1, FeedComment::query()->count());

        // The error is shown under the post it belongs to, with what was typed kept.
        $html = (string) $this->actingAs($farmer)->withSession(['errors' => (new \Illuminate\Support\ViewErrorBag)->put('default', new \Illuminate\Support\MessageBag(['body' => ['Write your comment first.']])),
            '_old_input' => ['comment_post_id' => (string) $post->id, 'body' => 'draft']])
            ->get(route('planting-advisories.index'))->getContent();
        $this->assertMatchesRegularExpression('/class="form-control is-invalid"[^>]*>draft<\/textarea>\s*<div class="invalid-feedback d-block" role="alert">Write your comment first\.<\/div>/', $html);
    }

    public function test_the_messages_are_in_filipino_for_a_filipino_farmer(): void
    {
        $post = $this->feedPost($this->mao());
        $farmer = $this->farmer(['preferred_language' => 'fil']);

        $this->actingAs($farmer)
            ->post(route('community-feed.comments.store', $post), ['body' => ''])
            ->assertSessionHasErrors(['body' => 'Isulat muna ang inyong komento.']);
        $this->actingAs($farmer)
            ->post(route('community-feed.comments.store', $post), ['body' => 'Salamat po'])
            ->assertSessionHas('success', 'Nai-post na ang inyong komento.');
    }

    public function test_an_archived_post_takes_no_farmer_comment(): void
    {
        $post = $this->feedPost($this->mao(), ['archived_at' => now()]);
        $farmer = $this->farmer();

        $this->actingAs($farmer)->post(route('community-feed.comments.store', $post), ['body' => 'Can I still join?'])->assertForbidden();
        $this->assertDatabaseMissing('feed_comments', ['feed_post_id' => $post->id]);
        $this->actingAs($farmer)->get(route('planting-advisories.index'))->assertOk()->assertDontSee('Seed distribution on Friday');
    }

    public function test_farmers_still_cannot_react_post_edit_archive_or_delete(): void
    {
        $post = $this->feedPost($this->mao());
        $farmer = $this->farmer();
        $announcements = route('planting-advisories.index').'#announcements';

        $this->actingAs($farmer)->post(route('community-feed.reactions.store', $post), ['type' => 'Like'])->assertRedirect($announcements);
        $this->actingAs($farmer)->patch(route('community-feed.update', $post), ['title' => 'x', 'body' => 'x'])->assertRedirect($announcements);
        $this->actingAs($farmer)->patch(route('community-feed.archive', $post))->assertRedirect($announcements);
        $this->actingAs($farmer)->delete(route('community-feed.destroy', $post))->assertRedirect($announcements);
        $this->actingAs($farmer)->post(route('community-feed.store'), ['title' => 'x', 'body' => 'x'])->assertForbidden();

        $this->assertDatabaseMissing('feed_reactions', ['user_id' => $farmer->id]);
        $this->assertSame('Seed distribution on Friday', $post->fresh()->title);
        $this->assertNull($post->fresh()->archived_at);
    }
}
