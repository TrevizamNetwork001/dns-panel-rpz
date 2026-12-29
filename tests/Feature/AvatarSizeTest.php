<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AvatarSizeTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_athlete_is_enlarged_in_picker_profile_and_menu(): void
    {
        foreach (['escudo' => 3, 'gato' => 1] as $avatar => $count) {
            $user = User::factory()->admin()->create(['avatar' => $avatar]);
            $html = $this->actingAs($user)->get(route('profile.show'))->assertOk()->getContent();
            $this->assertSame($count, substr_count($html, 'class="user-avatar-symbol avatar-athlete">🏋️'));
            $this->assertStringContainsString('class="user-avatar-symbol">🐱', $html);
        }
    }
}
