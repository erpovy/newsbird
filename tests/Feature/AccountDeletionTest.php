<?php

namespace Tests\Feature;

use App\Models\ArchiveSearch;
use App\Models\Subscription;
use App\Models\Tracker;
use App\Models\User;
use App\Services\Iyzico\IyzicoException;
use App\Services\Iyzico\IyzicoGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Mockery\MockInterface;
use Tests\TestCase;

class AccountDeletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_delete_their_account_with_their_password(): void
    {
        $user = User::factory()->create();
        $tracker = Tracker::factory()->for($user)->create();
        $archiveSearch = ArchiveSearch::factory()->for($user)->create();
        DB::table('password_reset_tokens')->insert(['email' => $user->email, 'token' => 'x', 'created_at' => now()]);

        $this->actingAs($user)
            ->delete(route('account.destroy'), ['password' => 'password'])
            ->assertRedirect(route('home'));

        $this->assertGuest();
        $this->assertModelMissing($user);
        $this->assertModelMissing($tracker);
        $this->assertModelMissing($archiveSearch);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
    }

    public function test_account_is_kept_when_the_password_is_wrong(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->delete(route('account.destroy'), ['password' => 'wrong-password'])
            ->assertSessionHasErrors('password', errorBag: 'deleteAccount');

        $this->assertModelExists($user);
    }

    public function test_deleting_an_account_cancels_the_subscription_first(): void
    {
        $subscription = Subscription::factory()->create();
        $user = $subscription->user;

        $this->mock(IyzicoGateway::class, fn (MockInterface $mock) => $mock->shouldReceive('cancel')
            ->with($subscription->iyzico_subscription_reference)->once());

        $this->actingAs($user)->delete(route('account.destroy'), ['password' => 'password'])->assertRedirect(route('home'));

        $this->assertModelMissing($user);
        $this->assertModelMissing($subscription);
    }

    public function test_account_is_kept_when_the_subscription_cannot_be_cancelled(): void
    {
        $user = Subscription::factory()->create()->user;

        $this->mock(IyzicoGateway::class, fn (MockInterface $mock) => $mock->shouldReceive('cancel')->andThrow(new IyzicoException('hata')));

        $this->actingAs($user)
            ->delete(route('account.destroy'), ['password' => 'password'])
            ->assertSessionHasErrors('password', errorBag: 'deleteAccount');

        $this->assertModelExists($user);
        $this->assertAuthenticatedAs($user);
    }

    public function test_admins_cannot_delete_their_own_account(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->delete(route('account.destroy'), ['password' => 'password'])->assertForbidden();

        $this->assertModelExists($admin);
    }
}
