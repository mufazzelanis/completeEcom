<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** A customer who ordered with a phone number signs in with that number, however they type it. */
class PhoneLoginTest extends TestCase
{
    use RefreshDatabase;

    public static function typedForms(): array
    {
        return [
            'local' => ['01712345678'],
            'with +880' => ['+8801712345678'],
            'with 880' => ['8801712345678'],
            'spaces and dash' => ['017-1234 5678'],
            'bangla digits' => ['০১৭১২৩৪৫৬৭৮'],
        ];
    }

    #[DataProvider('typedForms')]
    public function test_customer_stored_as_local_number_can_sign_in_with_any_form(string $typed): void
    {
        $user = User::factory()->create(['phone' => '01712345678', 'role' => 'customer']);

        $this->post('/login', ['email' => $typed, 'password' => 'password']);

        $this->assertAuthenticatedAs($user);
    }

    public function test_older_account_stored_with_country_code_signs_in_with_local_number(): void
    {
        $user = User::factory()->create(['phone' => '+8801812345678', 'role' => 'customer']);

        $this->post('/login', ['email' => '01812345678', 'password' => 'password']);

        $this->assertAuthenticatedAs($user);
    }

    public function test_wrong_password_with_phone_is_rejected(): void
    {
        User::factory()->create(['phone' => '01712345678', 'role' => 'customer']);

        $this->post('/login', ['email' => '01712345678', 'password' => 'wrong-password']);

        $this->assertGuest();
    }
}
