<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UserAvatarInitialsTest extends TestCase
{
    use RefreshDatabase;

    public function test_initials_handle_single_name_multiple_names_and_accents(): void
    {
        $single = new User(['name' => 'John']);
        $this->assertSame('J', $single->initials());

        $two = new User(['name' => 'Juan Carlos']);
        $this->assertSame('JC', $two->initials());

        $multi = new User(['name' => 'Juan Dela Cruz']);
        $this->assertSame('JC', $multi->initials());

        $accentedSingle = new User(['name' => 'Élodie']);
        $this->assertSame('É', $accentedSingle->initials());

        $accentedMulti = new User(['name' => 'José María Álvarez']);
        $this->assertSame('JÁ', $accentedMulti->initials());

        $spaced = new User(['name' => '  Ana   Cruz  ']);
        $this->assertSame('AC', $spaced->initials());
    }

    public function test_topbar_shows_initials_fallback_and_avatar_image_when_set(): void
    {
        Storage::fake('public');

        $farmer = User::factory()->create([
            'name' => 'Juan Carlos',
            'role' => User::ROLE_FARMER,
            'email_verified_at' => now(),
            'avatar_path' => null,
        ]);

        $htmlWithoutAvatar = $this->actingAs($farmer)
            ->get(route('farmer.dashboard'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString(__('farmer.nav.account_menu', ['name' => 'Juan Carlos']), $htmlWithoutAvatar);
        $this->assertStringContainsString('ic-user-avatar-initials', $htmlWithoutAvatar);
        $this->assertStringContainsString('>JC<', $htmlWithoutAvatar);
        $this->assertStringNotContainsString('ic-user-avatar-icon', $htmlWithoutAvatar);

        $farmer->forceFill(['avatar_path' => 'avatars/john.jpg'])->save();

        $htmlWithAvatar = $this->actingAs($farmer->fresh())
            ->get(route('farmer.dashboard'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('/storage/avatars/john.jpg', $htmlWithAvatar);
        $this->assertStringNotContainsString('ic-user-avatar-initials', $htmlWithAvatar);
        $this->assertStringNotContainsString('ic-user-avatar-icon', $htmlWithAvatar);
    }
}
