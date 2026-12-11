<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class LogoutBackHistoryTest extends TestCase
{
    use RefreshDatabase;

    private function createActiveUser(): User
    {
        $role = Role::create([
            'RoleID' => 'R002',
            'RoleName' => 'User',
        ]);

        return User::create([
            'UserID' => 'U001',
            'Email' => 'reader@example.com',
            'FullName' => 'Bạn Đọc',
            'PasswordHash' => Hash::make('secret123'),
            'RoleID' => $role->RoleID,
            'Phone' => '0901234567',
            'Status' => true,
        ]);
    }

    public function test_web_responses_include_no_cache_headers_to_prevent_back_history(): void
    {
        $user = $this->createActiveUser();

        foreach (['/login', '/'] as $uri) {
            $response = $this->get($uri);
            $response->assertStatus(200);
            $this->assertNoCacheHeaders($response);
        }

        $profileResponse = $this->actingAs($user)->get(route('profile.show'));
        $profileResponse->assertStatus(200);
        $this->assertNoCacheHeaders($profileResponse);
    }

    public function test_logout_invalidates_session_and_redirects_back_to_login_on_protected_routes(): void
    {
        $user = $this->createActiveUser();

        $loginResponse = $this->post(route('login.store'), [
            'Email' => $user->Email,
            'password' => 'secret123',
        ]);
        $loginResponse->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);

        $logoutResponse = $this->post(route('logout'));
        $logoutResponse->assertRedirect(route('login'));
        $logoutResponse->assertSessionHas('logged_out', true);
        $this->assertGuest();

        $loginPageResponse = $this->get(route('login'));
        $loginPageResponse->assertStatus(200);
        $loginPageResponse->assertSee('just_logged_out', false);

        // Mô phỏng trình duyệt bấm lùi trang về một route cần đăng nhập
        $backToProfile = $this->get(route('profile.show'));
        $backToProfile->assertRedirect(route('login'));
    }

    private function assertNoCacheHeaders($response): void
    {
        $cacheControl = (string) $response->headers->get('Cache-Control');
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertStringContainsString('no-cache', $cacheControl);
        $this->assertStringContainsString('must-revalidate', $cacheControl);
        $this->assertSame('no-cache', $response->headers->get('Pragma'));
        $this->assertSame('Sat, 01 Jan 2000 00:00:00 GMT', $response->headers->get('Expires'));
    }
}
