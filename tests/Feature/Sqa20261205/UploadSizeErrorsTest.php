<?php

namespace Tests\Feature\Sqa20261205;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * SQA run 2026-12-05: TC-PRF-007, TC-FED-005, TC-IMP-006. Each oversized upload gets its own size error,
 * never "failed to upload" or a bare HTTP 413.
 */
class UploadSizeErrorsTest extends TestCase
{
    use RefreshDatabase;

    private function mao(array $attributes = []): User
    {
        return User::factory()->maoPersonnel()->create(array_merge(['status' => User::STATUS_ACTIVE, 'privacy_agreed_at' => now()], $attributes));
    }

    /** A file PHP refused before Laravel saw it (over upload_max_filesize). */
    private function refusedByPhp(string $name, string $mime): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'up');

        return new UploadedFile($path, $name, $mime, UPLOAD_ERR_INI_SIZE, true);
    }

    public function test_php_limits_are_above_the_apps_largest_upload_rule(): void
    {
        // The feed and message attachments allow 50 MB (max:51200); PHP must accept at least that much.
        $this->assertGreaterThanOrEqual(51200 * 1024, \App\Support\UploadSizeMessage::serverLimitBytes(), 'php.ini upload_max_filesize/post_max_size are below 50 MB');
    }

    public function test_TC_FED_005_repo_php_settings_are_55m_with_errors_hidden(): void
    {
        // 2026-12-07: ~55M (a little above the 50 MB attachment rule) and PHP's own warning never shown.
        $ini = file_get_contents(base_path('public/.user.ini'));
        $this->assertStringContainsString('upload_max_filesize = 55M', $ini);
        $this->assertStringContainsString('post_max_size = 55M', $ini);
        $this->assertStringContainsString('display_errors = Off', $ini);
        foreach (['scripts/start-apache-dev.ps1', 'scripts/iclimate-services.ps1', 'tests/Browser/serve.mjs'] as $file) {
            $text = file_get_contents(base_path($file));
            $this->assertStringContainsString('post_max_size=55M', $text, $file);
            $this->assertStringContainsString('display_errors=0', $text, $file);
        }
        $this->assertStringContainsString('client_max_body_size 56m', file_get_contents(base_path('deploy/nginx/iclimate.conf')));
    }

    public function test_TC_FED_005_message_attachment_over_50_mb_gets_the_plain_size_error(): void
    {
        Storage::fake('public');
        $farmer = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'privacy_agreed_at' => now()]);
        $this->actingAs($farmer)
            ->postJson(route('messages.store'), ['recipient_id' => $this->mao()->id, 'attachment' => UploadedFile::fake()->create('video.mp4', 60 * 1024, 'video/mp4')])
            ->assertStatus(422)
            ->assertJsonPath('errors.attachment.0', 'File is larger than 50 MB. Choose a smaller file and try again.');
    }

    public function test_TC_FED_005_pages_carry_the_limit_for_the_browser_check(): void
    {
        // MAO posts from the planner's Announcements tab (the feed index redirects there).
        $html = $this->actingAs($this->mao())->get('/mao/planner')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<meta name="iclimate-upload-limit" data-max-kb="51200" content="File is larger than 50 MB\. Choose a smaller file and try again\.">/', (string) $html);
    }

    public function test_TC_PRF_007_profile_photo_over_2_mb_gets_the_size_error(): void
    {
        Storage::fake('public');
        $farmer = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'privacy_agreed_at' => now()]);

        $this->actingAs($farmer)->from(route('profile.edit'))
            ->post(route('profile.photo.update'), ['photo' => UploadedFile::fake()->image('big.png', 100, 100)->size(3072)])
            ->assertSessionHasErrors(['photo' => 'The photo field must not be greater than 2048 kilobytes.']);

        $this->actingAs($farmer)->from(route('profile.edit'))
            ->post(route('profile.photo.update'), ['photo' => $this->refusedByPhp('big.png', 'image/png')])
            ->assertSessionHasErrors(['photo' => 'The photo must not be greater than 2 MB.']);
    }

    public function test_TC_FED_005_feed_attachment_over_50_mb_gets_the_size_error(): void
    {
        Storage::fake('public');
        $post = ['title' => 'T', 'body' => 'B', 'category' => 'training', 'visibility' => 'all_farmers'];

        $this->actingAs($this->mao())->from(route('community-feed.index'))
            ->post(route('community-feed.store'), $post + ['attachments' => [UploadedFile::fake()->create('video.mp4', 60 * 1024, 'video/mp4')]])
            ->assertSessionHasErrors(['attachments.0' => 'File is larger than 50 MB. Choose a smaller file and try again.']);   // 2026-12-07

        $response = $this->actingAs($this->mao())->from(route('community-feed.index'))
            ->post(route('community-feed.store'), $post + ['attachments' => [$this->refusedByPhp('video.mp4', 'video/mp4')]]);
        $response->assertSessionHasErrors(['attachments.0' => 'File is larger than 50 MB. Choose a smaller file and try again.']);   // 2026-12-07
        $this->assertStringNotContainsString('failed to upload', implode(' ', session('errors')->all()));
    }

    public function test_TC_IMP_006_csv_over_4_mb_gets_the_max_size_error(): void
    {
        $head = $this->mao(['is_mao_head' => true]);

        $this->actingAs($head)->from(route('records.import', ['type' => 'climate-records']))
            ->post(route('records.import.store', ['type' => 'climate-records']), ['file' => UploadedFile::fake()->create('big.csv', 5 * 1024, 'text/csv')])
            ->assertSessionHasErrors(['file' => 'The file field must not be greater than 4096 kilobytes.']);

        $this->actingAs($head)->from(route('records.import', ['type' => 'climate-records']))
            ->post(route('records.import.store', ['type' => 'climate-records']), ['file' => $this->refusedByPhp('big.csv', 'text/csv')])
            ->assertSessionHasErrors(['file' => 'The file must not be greater than 4 MB.']);
    }

    public function test_a_request_over_the_server_limit_gets_a_clear_page_not_a_bare_413(): void
    {
        // Laravel refuses a request only above post_max_size, which may be larger than upload_max_filesize (e.g. 110M
        // and 100M): send more than both, or the request is not "too large" on such a machine.
        $tooBig = max(\App\Support\UploadSizeMessage::serverLimitBytes(), \App\Support\UploadSizeMessage::iniBytes((string) ini_get('post_max_size'))) + 1024;
        $total = \App\Support\UploadSizeMessage::humanSize((int) floor(\App\Support\UploadSizeMessage::serverLimitBytes() / 1024));

        // TC-FED-005 (2026-12-07): on the feed and in messages a request that big is an attachment: plain words.
        $this->actingAs($this->mao())
            ->call('POST', route('community-feed.store'), [], [], [], ['CONTENT_LENGTH' => $tooBig])
            ->assertStatus(413)
            ->assertSee('File is larger than 50 MB. Choose a smaller file and try again.', false)
            ->assertDontSee('Content-Length', false);

        $this->actingAs($this->mao())
            ->call('POST', route('community-feed.store'), [], [], [], ['CONTENT_LENGTH' => $tooBig, 'HTTP_ACCEPT' => 'application/json'])
            ->assertStatus(413)
            ->assertJsonPath('message', 'File is larger than 50 MB. Choose a smaller file and try again.');

        $farmer = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'privacy_agreed_at' => now()]);
        $this->actingAs($farmer)
            ->call('POST', route('messages.store'), [], [], [], ['CONTENT_LENGTH' => $tooBig, 'HTTP_ACCEPT' => 'application/json'])
            ->assertStatus(413)
            ->assertJsonPath('message', 'File is larger than 50 MB. Choose a smaller file and try again.');

        // Elsewhere the general limit is named.
        $this->actingAs($farmer)
            ->call('POST', route('profile.photo.update'), [], [], [], ['CONTENT_LENGTH' => $tooBig, 'HTTP_ACCEPT' => 'application/json'])
            ->assertStatus(413)
            ->assertJsonPath('message', "The file is too large. Uploads must not be greater than {$total} in total. Choose a smaller file and try again.");
    }
}
