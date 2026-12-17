<?php

namespace Tests\Feature;

use App\Http\Controllers\userInfo;
use App\Models\AdminUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class LoginMobileNumberTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('admin-login:ip:127.0.0.1');
    }

    private function admin(string $mail, ?string $contact): AdminUser
    {
        return AdminUser::forceCreate([
            'fullName' => 'Shop Owner', 'mail' => $mail, 'contactNumber' => $contact,
            'password' => Hash::make('shop-secret'), 'role' => 'admin', 'businessId' => 1,
        ]);
    }

    public function test_mobile_numbers_are_normalised(): void
    {
        foreach (['01711234567', '01711-234567', '+880 1711 234567', '8801711234567', '008801711234567', '০১৭১১-২৩৪৫৬৭'] as $input) {
            $this->assertSame('01711234567', userInfo::normalizeMobile($input), $input);
        }
        foreach (['0171123456', '02711234567', 'abc01711234567', '', null] as $input) {
            $this->assertNull(userInfo::normalizeMobile($input));
        }
    }

    public function test_admin_can_sign_in_with_the_mobile_number_in_any_stored_format(): void
    {
        $this->admin('owner@shop.test', '+880 1711-234567');

        $this->from(route('userLogin'))->post(route('adminLogin'), [
            'userMail' => '০১৭১১২৩৪৫৬৭', 'password' => 'shop-secret',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticated('admin');
    }

    public function test_email_sign_in_still_works(): void
    {
        $this->admin('owner@shop.test', '01711234567');

        $this->from(route('userLogin'))->post(route('adminLogin'), [
            'userMail' => 'owner@shop.test', 'password' => 'shop-secret',
        ])->assertRedirect(route('dashboard'));
    }

    public function test_a_number_shared_by_two_accounts_signs_nobody_in(): void
    {
        $this->admin('one@shop.test', '01711234567');
        $this->admin('two@shop.test', '01711-234567');

        $this->from(route('userLogin'))->post(route('adminLogin'), [
            'userMail' => '01711234567', 'password' => 'shop-secret',
        ])->assertRedirect(route('userLogin'))
            ->assertSessionHas('login_notice', ['type' => 'error', 'key' => 'invalid_credentials']);

        $this->assertGuest('admin');
    }

    public function test_text_that_is_neither_email_nor_mobile_is_rejected(): void
    {
        $this->from(route('userLogin'))->post(route('adminLogin'), [
            'userMail' => 'owner', 'password' => 'shop-secret',
        ])->assertRedirect(route('userLogin'))->assertSessionHasErrors('userMail');
    }

    public function test_throttled_sign_in_shows_the_sign_in_page_with_a_wait_message(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->from(route('userLogin'))->post(route('adminLogin'), [
                'userMail' => '01711234567', 'password' => 'wrong',
            ]);
        }

        $this->post(route('adminLogin'), ['userMail' => '01711234567', 'password' => 'wrong'])
            ->assertTooManyRequests()
            ->assertHeader('Retry-After')
            ->assertSee('rn-login-form', false)
            ->assertSee('Too many attempts. Please wait 1 minute and try again.');
    }

    public function test_sign_in_page_shows_the_support_number_and_can_hide_it(): void
    {
        config(['app.support_phone' => '01678-909091']);
        $this->get(route('userLogin'))
            ->assertOk()
            ->assertSee('href="tel:01678909091"', false)
            ->assertSee('Call support: 01678-909091');

        config(['app.support_phone' => '']);
        $this->get(route('userLogin'))->assertOk()->assertDontSee('tel:', false);
    }
}
