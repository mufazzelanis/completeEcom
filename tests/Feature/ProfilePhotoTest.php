<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfilePhotoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Setting::set('two_factor_enabled', '0');
        $this->withHeaders(['Accept' => 'application/json']);
    }

    private function photo(int $w = 900, int $h = 600): UploadedFile
    {
        return UploadedFile::fake()->image('me.jpg', $w, $h);
    }

    public function test_a_customer_adds_changes_and_removes_their_photo(): void
    {
        $user = User::factory()->create(['role' => 'customer']);
        $this->actingAs($user)->post('/account/photo', ['photo' => $this->photo()])->assertOk()->assertJsonStructure(['message', 'url']);
        $first = $user->fresh()->avatar;
        Storage::disk('public')->assertExists($first);
        $size = getimagesizefromstring(Storage::disk('public')->get($first));
        $this->assertSame([400, 400], [$size[0], $size[1]]);
        $this->get('/account/profile')->assertOk()->assertSee(basename($first));

        $this->post('/account/photo', ['photo' => $this->photo(300, 700)])->assertOk();
        $second = $user->fresh()->avatar;
        $this->assertNotSame($first, $second);
        Storage::disk('public')->assertMissing($first);

        $this->delete('/account/photo')->assertOk();
        $this->assertNull($user->fresh()->avatar);
        Storage::disk('public')->assertMissing($second);
        $this->get('/account/profile')->assertOk()->assertDontSee('ui-avatars.com');
    }

    public function test_only_real_pictures_are_accepted(): void
    {
        $user = User::factory()->create(['role' => 'customer']);
        $this->actingAs($user);
        $bad = [
            UploadedFile::fake()->createWithContent('x.jpg', '<?php echo 1;'),
            UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
            UploadedFile::fake()->createWithContent('x.png', "\x89PNG\r\n\x1a\n" . str_repeat('x', 50)),
            UploadedFile::fake()->create('big.jpg', 9000, 'image/jpeg'),
        ];
        foreach ($bad as $file) {
            $this->post('/account/photo', ['photo' => $file])->assertStatus(422);
        }
        $this->post('/account/photo')->assertStatus(422);
        $this->assertNull($user->fresh()->avatar);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_a_phone_photo_is_turned_upright_and_loses_its_hidden_data(): void
    {
        if (! function_exists('exif_read_data')) {
            $this->markTestSkipped('No exif on this PHP.');
        }
        // left half red, right half blue, marked "turn 90° clockwise": red has to end up on top
        $im = imagecreatetruecolor(600, 600);
        imagefilledrectangle($im, 0, 0, 299, 599, imagecolorallocate($im, 255, 0, 0));
        imagefilledrectangle($im, 300, 0, 599, 599, imagecolorallocate($im, 0, 0, 255));
        ob_start();
        imagejpeg($im, null, 95);
        $jpg = ob_get_clean();
        $exif = "Exif\0\0MM\0\x2A\0\0\0\x08\0\x01\x01\x12\0\x03\0\0\0\x01\0\x06\0\0\0\0\0\0";
        $jpg = substr($jpg, 0, 2) . "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($jpg, 2);

        $user = User::factory()->create(['role' => 'customer']);
        $this->actingAs($user)->post('/account/photo', ['photo' => UploadedFile::fake()->createWithContent('p.jpg', $jpg)])->assertOk();
        $bytes = Storage::disk('public')->get($user->fresh()->avatar);
        $this->assertStringNotContainsString('Exif', $bytes);
        $out = imagecreatefromstring($bytes);
        $top = imagecolorsforindex($out, imagecolorat($out, 200, 50));
        $bottom = imagecolorsforindex($out, imagecolorat($out, 200, 350));
        $this->assertGreaterThan(200, $top['red']);
        $this->assertGreaterThan(200, $bottom['blue']);
    }

    public function test_every_staff_member_has_a_profile_page_and_the_photo_shows_in_the_panel(): void
    {
        $this->get('/admin/profile')->assertRedirect('/login');
        $this->post('/account/photo', ['photo' => $this->photo()])->assertUnauthorized();
        $this->actingAs(User::factory()->create(['role' => 'customer']))->get('/admin/profile')->assertForbidden();
        foreach (['admin', 'staff'] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user)->post('/account/photo', ['photo' => $this->photo()])->assertOk();
            $html = $this->actingAs($user->fresh())->get('/admin/profile')->assertOk()->getContent();
            $this->assertSame(2, substr_count($html, 'src="' . $user->fresh()->photo_url), $role);
        }
    }

    public function test_someone_elses_photo_needs_the_right_to_edit_users(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $admin = User::factory()->create(['role' => 'admin']);
        $staff = User::factory()->create(['role' => 'staff']);

        $this->actingAs($staff)->post("/admin/users/{$customer->id}/photo", ['photo' => $this->photo()])->assertForbidden();
        $this->actingAs($customer)->delete("/admin/users/{$admin->id}/photo")->assertForbidden();

        $this->actingAs($admin)->post("/admin/users/{$customer->id}/photo", ['photo' => $this->photo()])->assertOk();
        $path = $customer->fresh()->avatar;
        $this->get("/admin/users/{$customer->id}")->assertOk()->assertSee(basename($path));
        $this->get('/admin/users')->assertOk()->assertSee(basename($path));
        $this->delete("/admin/users/{$customer->id}/photo")->assertOk();
        Storage::disk('public')->assertMissing($path);
    }

    public function test_the_social_photo_is_used_until_there_is_an_own_one_and_the_file_goes_with_the_account(): void
    {
        $user = User::factory()->create(['role' => 'customer', 'avatar_url' => 'https://lh3.example.com/a.jpg']);
        $this->assertSame('https://lh3.example.com/a.jpg', $user->photo_url);
        $this->actingAs($user)->post('/account/photo', ['photo' => $this->photo()])->assertOk();
        $user = $user->fresh();
        $this->assertStringContainsString('avatars/', $user->photo_url);
        $user->delete();
        $this->assertSame([], Storage::disk('public')->allFiles());
    }
}
