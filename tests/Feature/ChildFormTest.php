<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ChildFormTest extends TestCase
{
    use RefreshDatabase;

    private function parent(): User
    {
        $u = User::create(['first_name' => 'P', 'last_name' => 'Q', 'name' => 'P Q', 'email' => 'cf@example.test', 'password' => Hash::make('password-example')]);
        $u->forceFill(['role' => User::ROLE_PARENT, 'email_verified_at' => now()])->save();

        return $u;
    }

    public function test_child_can_be_added_by_name_and_dropdown_choices(): void
    {
        $p = $this->parent();
        $this->actingAs($p)->get(route('dashboard.children.create'))->assertOk()
            ->assertSee('name="age"', false)->assertDontSee('name="interests"', false);
        $this->post(route('dashboard.children.store'), ['name' => 'Mia', 'age' => 3, 'pronouns' => 'She/her'])
            ->assertRedirect(route('dashboard.children.index'));
        $child = $p->children()->firstOrFail();
        $this->assertSame(3, (int) $child->date_of_birth->diffInYears(now()));
        $this->assertSame('She/her', $child->pronouns);
    }

    public function test_age_is_required_and_editing_keeps_other_saved_details(): void
    {
        $p = $this->parent();
        $this->actingAs($p)->post(route('dashboard.children.store'), ['name' => 'Mia'])->assertSessionHasErrors('age');
        $child = $p->children()->create(['name' => 'Leo', 'date_of_birth' => now()->subYears(4)->toDateString(), 'interests' => 'Trains']);
        $this->get(route('dashboard.children.edit', $child))->assertOk();
        $this->put(route('dashboard.children.update', $child), ['name' => 'Leo', 'age' => 5])->assertRedirect();
        $child->refresh();
        $this->assertSame(5, (int) $child->date_of_birth->diffInYears(now()));
        $this->assertSame('Trains', $child->interests);
    }

    public function test_profile_page_uses_the_same_age_dropdown(): void
    {
        $p = $this->parent();
        $child = $p->children()->create(['name' => 'Leo', 'date_of_birth' => now()->subYears(4)->subMonths(2)->toDateString()]);
        $before = $child->date_of_birth->toDateString();
        $this->actingAs($p)->get(route('dashboard.profile'))->assertOk()->assertSee('children[0][age]', false);
        $this->put(route('dashboard.profile.update'), [
            'first_name' => 'P', 'last_name' => 'Q', 'children' => [['id' => $child->id, 'name' => 'Leo B', 'age' => 4], ['name' => 'Ana', 'age' => 1]],
        ])->assertSessionHasNoErrors();
        $this->assertSame($before, $child->refresh()->date_of_birth->toDateString()); // same age keeps the saved date
        $this->assertSame('Leo B', $child->name);
        $this->assertSame(2, $p->children()->count());
    }
}
