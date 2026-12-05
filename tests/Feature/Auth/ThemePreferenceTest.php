<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Each account owns its theme: stored on the user row, rendered server-side, never shared. */
class ThemePreferenceTest extends TestCase
{
    use \Tests\Support\ActsAsRoles;

    public function test_choice_is_saved_for_that_user_only_and_rendered_on_next_load(): void
    {
        $a = Fixtures::patient();
        $b = Fixtures::patient();
        $this->asPatient($a)->postJson(route('account.theme'), ['theme' => 'dark'])->assertOk()->assertJson(['theme' => 'dark']);

        $this->assertSame('dark', User::find($a->user_id)->theme_preference);
        $this->assertSame('auto', User::find($b->user_id)->theme_preference);

        $this->asPatient($a)->get(route('patient.dashboard'))->assertSee('data-theme-pref="dark"', false)->assertSee('data-bs-theme="dark"', false);
        $this->asPatient($b)->get(route('patient.dashboard'))->assertSee('data-theme-pref="auto"', false);
    }

    public function test_invalid_value_is_rejected(): void
    {
        $a = Fixtures::patient();
        $this->asPatient($a)->postJson(route('account.theme'), ['theme' => 'neon'])->assertStatus(422);
    }

    public function test_guests_cannot_set_a_theme(): void
    {
        $this->postJson(route('account.theme'), ['theme' => 'dark'])->assertStatus(401);
    }
}
