<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LegalPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_privacy_and_terms_pages_are_public(): void
    {
        $this->get(route('legal.privacy'))->assertOk()->assertSee('Aydınlatma Metni');
        $this->get(route('legal.terms'))->assertOk()->assertSee('Kullanım Şartları');
    }

    public function test_registration_requires_accepting_the_terms(): void
    {
        $this->post(route('register'), [
            'name' => 'Ayşe Yılmaz',
            'email' => 'ayse@example.com',
            'password' => 'Secret-pass-123',
            'password_confirmation' => 'Secret-pass-123',
        ])->assertSessionHasErrors('terms');

        $this->assertDatabaseMissing('users', ['email' => 'ayse@example.com']);
    }

    public function test_user_can_register_after_accepting_the_terms(): void
    {
        $this->post(route('register'), [
            'name' => 'Ayşe Yılmaz',
            'email' => 'ayse@example.com',
            'password' => 'Secret-pass-123',
            'password_confirmation' => 'Secret-pass-123',
            'terms' => '1',
        ])->assertSessionHasNoErrors();

        $this->assertTrue(User::where('email', 'ayse@example.com')->exists());
    }
}
