<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PruneLogsTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_old_throwaway_rows_are_removed(): void
    {
        $cat = Category::forceCreate(['name' => 'C', 'slug' => 'c']);
        $p = Product::forceCreate(['category_id' => $cat->id, 'name' => 'P', 'slug' => 'p', 'price' => 1, 'stock' => 1, 'is_active' => true, 'approval_status' => 'approved']);
        $user = User::factory()->create();
        DB::table('cache')->insert([['key' => 'old', 'value' => 'x', 'expiration' => time() - 10], ['key' => 'live', 'value' => 'x', 'expiration' => time() + 999]]);
        $cart = fn ($user, $days) => DB::table('carts')->insertGetId(['user_id' => $user, 'session_id' => 's' . uniqid(), 'product_id' => $p->id, 'quantity' => 1, 'created_at' => now()->subDays($days), 'updated_at' => now()]);
        $oldGuest = $cart(null, 40);
        $newGuest = $cart(null, 5);
        $oldCustomer = $cart($user->id, 400);
        $log = fn ($bot, $days) => DB::table('activity_logs')->insertGetId(['event' => 'x', 'description' => 'x', 'is_bot' => $bot, 'created_at' => now()->subDays($days)]);
        $oldBot = $log(true, 40);
        $recentHuman = $log(false, 40);
        $ancient = $log(false, 200);

        $this->artisan('maintenance:prune-logs')->assertSuccessful();

        $this->assertSame(['live'], DB::table('cache')->whereIn('key', ['old', 'live'])->pluck('key')->all());
        $this->assertEqualsCanonicalizing([$newGuest, $oldCustomer], DB::table('carts')->pluck('id')->all());
        $this->assertSame([$recentHuman], DB::table('activity_logs')->whereIn('id', [$oldBot, $recentHuman, $ancient])->pluck('id')->all());
    }
}
