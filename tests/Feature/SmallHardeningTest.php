<?php

namespace Tests\Feature;

use App\Models\Otp;
use App\Models\User;
use App\Services\Backup\GoogleDrive;
use App\Services\SearchConsole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Follow-ups to the Dec 2026 audit: profile phone, 2FA guessing, encrypted Google tokens. */
class SmallHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_phone_is_normalised_and_cannot_take_another_accounts_number(): void
    {
        User::factory()->create(['phone' => '01712345670']);
        $me = User::factory()->create(['phone' => null]);

        $this->actingAs($me)->patch(route('account.profile.update'), ['name' => 'Me', 'phone' => '+8801712345670'])
            ->assertSessionHasErrors('phone');
        $this->assertNull($me->fresh()->phone);

        $this->actingAs($me)->patch(route('account.profile.update'), ['name' => 'Me', 'phone' => '+880 1812-345670'])
            ->assertSessionHasNoErrors();
        $this->assertSame('01812345670', $me->fresh()->phone);
    }

    public function test_two_factor_codes_are_limited_per_account(): void
    {
        $user = User::factory()->create();
        Otp::generate($user->email, 'admin_2fa_login');
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class); // the per-IP route limit is separate

        for ($i = 0; $i < 10; $i++) {
            $this->withSession(['2fa_pending_user_id' => $user->id])->post(route('two-factor.verify'), ['code' => '000000']);
        }

        $this->withSession(['2fa_pending_user_id' => $user->id])->post(route('two-factor.verify'), ['code' => '000000'])
            ->assertSessionHasErrors(['code' => 'Too many wrong codes. Please try again in 15 minute(s).']);
    }

    public function test_google_tokens_are_stored_encrypted_and_old_plain_files_still_read(): void
    {
        Storage::fake('private');

        Storage::disk('private')->put(SearchConsole::OAUTH_FILE, json_encode(['refresh_token' => 'old-plain']));
        $this->assertSame('old-plain', SearchConsole::oauth()['refresh_token']);

        GoogleDrive::saveOauth(['refresh_token' => 'secret-token']);
        $this->assertStringNotContainsString('secret-token', Storage::disk('private')->get(GoogleDrive::OAUTH_FILE));
        $this->assertSame('secret-token', GoogleDrive::oauth()['refresh_token']);
    }
    public function test_excel_exports_write_formula_like_text_as_plain_text(): void
    {
        $export = new class implements \Maatwebsite\Excel\Concerns\FromArray {
            public function array(): array { return [['=HYPERLINK("http://x","click")', '-5', 'Rina']]; }
        };
        $file = tempnam(sys_get_temp_dir(), 'xl') . '.xlsx';
        file_put_contents($file, \Maatwebsite\Excel\Facades\Excel::raw($export, \Maatwebsite\Excel\Excel::XLSX));
        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file)->getActiveSheet();
        @unlink($file);

        $this->assertSame(\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING, $sheet->getCell('A1')->getDataType());
        $this->assertSame(\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC, $sheet->getCell('B1')->getDataType());
    }

    public function test_a_bad_date_in_an_admin_filter_is_ignored(): void
    {
        $this->assertNull(from_site_time('not-a-date'));
        $this->assertNull(from_site_time(['2026-01-01']));
    }
}
