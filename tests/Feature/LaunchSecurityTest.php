<?php
namespace Tests\Feature;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;
class LaunchSecurityTest extends TestCase
{
    use RefreshDatabase;
    private function user(): User {
        $u=User::create(['first_name'=>'Audit','last_name'=>'User','name'=>'Audit User','email'=>'audit@example.test','password'=>'StrongPassword123']);
        $u->forceFill(['role'=>User::ROLE_PARENT,'email_verified_at'=>now()])->save();return $u;
    }
    public function test_authenticated_json_is_not_cacheable(): void {
        \Illuminate\Support\Facades\Route::middleware('web')->get('/audit-private-json', fn () => response()->json(['private' => true]));
        $this->actingAs($this->user())->get('/audit-private-json')->assertOk()->assertHeader('Cache-Control', 'must-revalidate, no-cache, no-store, private');
    }
    public function test_deletion_link_requires_explicit_post_and_cannot_be_replayed(): void {
        $u=$this->user();$token='test-token';
        $u->forceFill(['deletion_token_hash'=>Hash::make($token),'deletion_token_expires_at'=>now()->addHour()])->save();
        $url=URL::temporarySignedRoute('settings.delete.confirm',now()->addHour(),['id'=>$u->id,'token'=>$token]);
        $this->get($url)->assertOk()->assertSee('Permanently delete my account');
        $this->assertDatabaseHas('users',['id'=>$u->id]);
        $this->post($url)->assertRedirect(route('login'));
        $this->assertDatabaseMissing('users',['id'=>$u->id]);
        $this->post($url)->assertNotFound();
    }
    public function test_unsigned_deletion_is_rejected(): void {
        $u=$this->user();$this->post(route('settings.delete.execute',['id'=>$u->id,'token'=>'invalid']))->assertForbidden();
        $this->assertDatabaseHas('users',['id'=>$u->id]);
    }
    public function test_stale_password_session_is_rejected(): void {
        $u=$this->user();$old=$u->password;
        $u->update(['password'=>'ChangedPassword123']);
        $this->actingAs($u)->withSession(['password_hash_web'=>$old])->get('/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();
    }
    public function test_changed_email_link_revalidates_address_ownership(): void {
        $u=$this->user();$token='test-token';
        $u->forceFill(['pending_email'=>'taken@example.test','email_change_token_hash'=>Hash::make($token),'email_change_token_expires_at'=>now()->addHour()])->save();
        User::create(['first_name'=>'Other','last_name'=>'User','name'=>'Other User','email'=>'taken@example.test','password'=>'StrongPassword123']);
        $url=URL::temporarySignedRoute('settings.email.verify',now()->addHour(),['id'=>$u->id,'token'=>$token]);
        $this->get($url)->assertSessionHasErrors('email');
        $this->assertSame('audit@example.test',$u->fresh()->email);
    }
}
