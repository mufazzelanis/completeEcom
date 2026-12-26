<?php

namespace Database\Seeders;

use App\Models\OrderFulfillment;
use App\Reports\Support\BdGeo;
use App\Reports\Support\Summary;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Realistic demo data (about 18 months of a Bangladeshi online shop) for developing and checking
 * the Report Center:  php artisan db:seed --class=DemoReportSeeder
 *
 * - Never runs in production.
 * - Every demo row is recognisable (orders DEMO-…, users @demo.test, SKU/purchase/expense/invoice
 *   references DEMO-…, slugs / sessions demo-…). Each run first deletes the previous demo rows,
 *   so re-running replaces the demo data and real data is never touched.
 *   Remove it only:  php artisan tinker --execute="(new Database\Seeders\DemoReportSeeder)->purge();"
 * - Rows go in with DB::table()->insert() so no model observer fires (no Telegram, mails, points,
 *   CRM, stock). The rows those observers would have written (status history, fulfillment,
 *   frozen item cost, stock ledger) are written here instead. Fixed random seed: reproducible.
 */
class DemoReportSeeder extends Seeder
{
    private int $now;
    private int $start;           // first shop day, 00:00 shop time, as a UTC epoch
    private int $days;
    private int $off;             // shop clock offset (seconds)
    private array $counts = [];
    private array $staff = [];    // id => weight
    private int $managerId;
    private string $pwd;
    private array $dayW = [];     // traffic weight per day index
    private array $usedPhones = [];

    private array $products = []; // id => info
    private array $orders = [];   // index => order data (with 'id' after insert)
    private array $identities = [];
    private array $landing = [];
    private array $coupons = [];

    public function run(): void
    {
        if (app()->environment('production')) {
            $this->say('DemoReportSeeder refuses to run in production.', 'error');

            return;
        }
        $t0 = microtime(true);
        mt_srand(42);
        DB::disableQueryLog();
        Summary::$enabled = false;

        $oldSpan = DB::table('orders')->where('order_number', 'like', 'DEMO-%')->selectRaw('MIN(created_at) a, MAX(created_at) b')->first();
        $this->purge(false);
        $this->say('Old demo rows removed.');

        $this->off = site_now()->getOffset();
        $this->now = time();
        $startLocal = Carbon::now(site_tz())->subMonths(18)->startOfDay();
        $this->start = $startLocal->getTimestamp();
        $this->days = (int) floor(($this->now - $this->start) / 86400) + 1;
        $this->pwd = Hash::make('password');
        $this->usedPhones = array_flip(DB::table('users')->whereNotNull('phone')->pluck('phone')->all());

        $this->dayWeights();
        $this->staffUsers();
        $this->catalog();
        $this->landingPages();
        $this->makeCoupons();
        $this->planOrders();
        $this->customers();
        $this->buildOrders();
        $this->insertOrders();
        $purchases = $this->purchases();
        $this->itemCosts();
        $this->returns();
        $this->stockLedger($purchases);
        $this->warehousesAndBatches();
        $this->payments();
        $this->reviewsWishlistsCarts();
        $this->traffic();
        $this->checkoutLeads();
        $this->expenses();
        $this->customInvoices();

        // the daily summaries: the new demo days and whatever the old demo data covered
        $span = Summary::orderSpan();
        if ($span) {
            $from = $span[0];
            $to = $span[1];
            if ($oldSpan && $oldSpan->a) {
                $from = min($from, site_time(Carbon::parse($oldSpan->a, 'UTC'))->toDateString());
                $to = max($to, site_time(Carbon::parse($oldSpan->b, 'UTC'))->toDateString());
            }
            $n = Summary::rebuildRange($from, $to);
            $this->say("Rebuilt {$n} summary days ({$from} → {$to}).");
        }
        Summary::$enabled = true;

        ksort($this->counts);
        foreach ($this->counts as $t => $n) {
            $this->say(sprintf('  %-26s %7d', $t, $n));
        }
        $this->say(sprintf('Demo data ready in %.1fs.', microtime(true) - $t0));
    }

    // â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ cleanup

    /** Deletes every demo row (FK-safe order). Real rows are never matched. */
    public function purge(bool $rebuild = true): void
    {
        $span = $rebuild ? DB::table('orders')->where('order_number', 'like', 'DEMO-%')->selectRaw('MIN(created_at) a, MAX(created_at) b')->first() : null;
        $users = DB::table('users')->where('email', 'like', '%@demo.test')->pluck('id')->all();
        $orders = DB::table('orders')->where('order_number', 'like', 'DEMO-%')->pluck('id')->all();
        $products = DB::table('products')->where('sku', 'like', 'DEMO-%')->pluck('id')->all();
        $del = function (string $table, string $col, array $ids) {
            foreach (array_chunk($ids, 1000) as $c) {
                DB::table($table)->whereIn($col, $c)->delete();
            }
        };

        DB::table('checkout_leads')->where('session_id', 'like', 'demo-%')->delete();
        $del('checkout_leads', 'order_id', $orders);
        $del('reviews', 'order_id', $orders);
        $del('reviews', 'user_id', $users);
        $del('reviews', 'product_id', $products);
        $del('stock_adjustments', 'order_id', $orders);
        $del('stock_adjustments', 'adjusted_by', $users);
        $del('stock_adjustments', 'product_id', $products);
        $del('returns', 'order_id', $orders);
        $del('payments', 'order_id', $orders);
        $del('orders', 'id', $orders);
        DB::table('purchases')->where('reference_no', 'like', 'DEMO-%')->delete();
        $del('purchases', 'created_by', $users);
        DB::table('suppliers')->where('email', 'like', '%@demo.test')->delete();
        DB::table('batches')->where('lot_number', 'like', 'DEMO-%')->delete();
        DB::table('warehouses')->where('code', 'like', 'DEMO-%')->delete();
        DB::table('expenses')->where('reference', 'like', 'DEMO-%')->delete();
        DB::table('custom_invoices')->where('number', 'like', 'DEMO-%')->delete();
        DB::table('visitor_sessions')->where('visitor_key', 'like', 'demo-%')->delete();
        DB::table('product_views')->where('session_id', 'like', 'demo-%')->delete();
        DB::table('search_queries')->where('session_id', 'like', 'demo-%')->delete();
        DB::table('wishlists')->where('session_id', 'like', 'demo-%')->delete();
        DB::table('carts')->where('session_id', 'like', 'demo-%')->delete();
        $del('wishlists', 'user_id', $users);
        $del('carts', 'user_id', $users);
        $del('product_price_histories', 'changed_by', $users);
        $del('product_price_histories', 'product_id', $products);
        $del('product_costs', 'updated_by', $users);
        $del('product_costs', 'product_id', $products);
        DB::table('landing_pages')->where('slug', 'like', 'demo-%')->delete();
        DB::table('coupons')->where('code', 'like', 'DEMO%')->delete();
        $del('products', 'id', $products);
        DB::table('categories')->where('slug', 'like', 'demo-%')->delete();
        DB::table('brands')->where('slug', 'like', 'demo-%')->delete();
        $del('users', 'id', $users);

        if ($span && $span->a) {
            Summary::rebuildRange(site_time(Carbon::parse($span->a, 'UTC'))->toDateString(), site_time(Carbon::parse($span->b, 'UTC'))->toDateString());
        }
    }

    // â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ helpers

    private function say(string $m, string $type = 'info'): void
    {
        $this->command ? $this->command->{$type === 'error' ? 'error' : 'line'}($m) : print($m . "\n");
    }

    private function r(): float
    {
        return mt_rand() / mt_getrandmax();
    }

    private function between(float $a, float $b): float
    {
        return $a + ($b - $a) * $this->r();
    }

    private function chance(float $p): bool
    {
        return $this->r() < $p;
    }

    private function pick(array $a)
    {
        return $a[mt_rand(0, count($a) - 1)];
    }

    /** Weighted pick: [key => weight]. */
    private function pickW(array $w)
    {
        $x = $this->r() * array_sum($w);
        foreach ($w as $k => $v) {
            $x -= $v;
            if ($x <= 0) {
                return $k;
            }
        }

        return array_key_last($w);
    }

    private function gauss(): float
    {
        $u = max(1e-9, $this->r());

        return sqrt(-2 * log($u)) * cos(2 * M_PI * $this->r());
    }

    private function ts(int $t): string
    {
        return gmdate('Y-m-d H:i:s', $t);
    }

    private function localDate(int $t): string
    {
        return gmdate('Y-m-d', $t + $this->off);
    }

    /** Epoch of a shop-clock date + hour. */
    private function at(string $date, float $hour = 0): int
    {
        return strtotime($date . ' 00:00:00 UTC') - $this->off + (int) round($hour * 3600);
    }

    private function hex(int $n): string
    {
        $s = '';
        while (strlen($s) < $n) {
            $s .= str_pad(dechex(mt_rand(0, 0xFFFFFF)), 6, '0', STR_PAD_LEFT);
        }

        return substr($s, 0, $n);
    }

    private function ins(string $table, array $rows): void
    {
        foreach (array_chunk($rows, 500) as $c) {
            DB::table($table)->insert($c);
        }
        $this->counts[$table] = ($this->counts[$table] ?? 0) + count($rows);
    }

    private function phone(): string
    {
        do {
            $p = '01' . $this->pick(['3', '7', '7', '8', '9', '9', '6', '5', '4']) . str_pad((string) mt_rand(0, 99999999), 8, '0', STR_PAD_LEFT);
        } while (isset($this->usedPhones[$p]));
        $this->usedPhones[$p] = true;

        return $p;
    }

    private function staffId(): int
    {
        return $this->pickW($this->staff);
    }

    /** A random moment on a traffic-weighted day (shop-hour profile), not after now. */
    private function randomMoment(int $fromTs = 0, int $toTs = PHP_INT_MAX): int
    {
        $fromDay = max(0, (int) floor(($fromTs - $this->start) / 86400));
        $toDay = min($this->days - 1, (int) floor((min($toTs, $this->now) - $this->start) / 86400));
        if ($toDay < $fromDay) {
            return min($this->now, max($fromTs, $this->start));
        }
        $w = array_slice($this->dayW, $fromDay, $toDay - $fromDay + 1, true);
        for ($i = 0; $i < 10; $i++) {
            $d = $this->pickW($w);
            $t = $this->start + $d * 86400 + $this->hourOfDay();
            if ($t >= $fromTs && $t <= min($toTs, $this->now)) {
                return $t;
            }
        }

        return max($fromTs, min($this->now, $toTs) - mt_rand(0, 3600));
    }

    private function hourOfDay(): int
    {
        static $h = [2, 1, 0.5, 0.3, 0.3, 0.4, 0.8, 1.5, 2.5, 3.5, 4.5, 5, 5, 5, 5, 5, 5.5, 5.5, 6, 6.5, 7.5, 8, 7, 4.5];

        return $this->pickW($h) * 3600 + mt_rand(0, 3599);
    }

    // â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ calendar

    private function dayWeights(): void
    {
        $eidFitr = ['2025-03-31', '2026-03-20'];
        $eidAdha = ['2025-06-07', '2026-05-27'];
        $puja = ['2025-10-01', '2026-10-20'];
        $sale1111 = ['2025-11-11', '2026-11-11'];
        $boishakh = ['2026-04-14'];
        $diff = fn (string $a, string $b) => (int) round((strtotime($a) - strtotime($b)) / 86400);

        for ($d = 0; $d < $this->days; $d++) {
            $date = gmdate('Y-m-d', strtotime(gmdate('Y-m-d', $this->start + $this->off)) + $d * 86400);
            $t = $d / max(1, $this->days - 1);
            $f = 0.45 + 0.85 * $t;                                     // growth
            $dow = (int) gmdate('N', strtotime($date));                // 5 = Friday
            $f *= [1 => 0.95, 2 => 1, 3 => 1, 4 => 1.05, 5 => 1.25, 6 => 1.15, 7 => 0.95][$dow];
            $dom = (int) substr($date, 8, 2);
            $f *= $dom <= 7 ? 1.1 : ($dom >= 20 && $dom <= 28 ? 0.92 : 1);
            foreach ($eidFitr as $e) {
                $x = $diff($e, $date);
                if ($x >= 1 && $x <= 30) {
                    $f *= 1.15 + 1.6 * max(0, 12 - $x) / 12;
                } elseif ($x >= -3 && $x <= 0) {
                    $f *= 0.45;
                }
            }
            foreach ($eidAdha as $e) {
                $x = $diff($e, $date);
                if ($x >= 1 && $x <= 12) {
                    $f *= 1.25 + 0.8 * (12 - $x) / 12;
                } elseif ($x >= -3 && $x <= 0) {
                    $f *= 0.5;
                }
            }
            foreach ($puja as $e) {
                $x = $diff($e, $date);
                $f *= ($x >= 0 && $x <= 6) ? 1.3 : 1;
            }
            foreach ($sale1111 as $e) {
                $x = abs($diff($e, $date));
                $f *= $x === 0 ? 2.2 : ($x <= 2 ? 1.3 : 1);
            }
            foreach ($boishakh as $e) {
                $x = $diff($e, $date);
                $f *= ($x >= 1 && $x <= 7) ? 1.35 : 1;
            }
            if (substr($date, 5) === '12-16') {
                $f *= 1.2;
            }
            $this->dayW[$d] = $f * $this->between(0.75, 1.25);
        }
    }

    // â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ people & catalog

    private function staffUsers(): void
    {
        $now = $this->ts($this->now);
        $created = $this->ts($this->start - 60 * 86400);
        $rows = [];
        foreach ([['Tanvir Ahmed', 'manager', 'tanvir.manager'], ['Sadia Islam', 'staff', 'sadia.staff'], ['Rakib Hasan', 'staff', 'rakib.staff'], ['Nusrat Jahan', 'staff', 'nusrat.staff']] as [$name, $role, $mail]) {
            $rows[] = $this->userRow($name, "{$mail}@demo.test", $role, $this->phone(), null, $created, $now);
        }
        $this->ins('users', $rows);
        $ids = DB::table('users')->where('email', 'like', '%.manager@demo.test')->orWhere('email', 'like', '%.staff@demo.test')->orderBy('id')->pluck('id')->all();
        $this->managerId = $ids[0];
        $this->staff = [$ids[0] => 1, $ids[1] => 3, $ids[2] => 3, $ids[3] => 2];
    }

    private function userRow(string $name, string $email, string $role, ?string $phone, ?string $gender, string $created, string $updated): array
    {
        return [
            'name' => $name, 'email' => $email, 'role' => $role, 'phone' => $phone, 'gender' => $gender,
            'password' => $this->pwd, 'is_active' => 1, 'email_verified_at' => $created,
            'created_at' => $created, 'updated_at' => $updated,
        ];
    }

    private function catalog(): void
    {
        $now = $this->ts($this->now);
        // categories: reuse by name, create the missing ones (slug demo-…)
        $catNames = ['Fashion', 'Beauty', 'Electronics', 'Home & Living', 'Grocery', 'Baby Care', 'Sports', 'Books'];
        $cats = [];
        foreach ($catNames as $i => $n) {
            $id = DB::table('categories')->where('name', $n)->value('id');
            if (! $id) {
                $id = DB::table('categories')->insertGetId([
                    'name' => $n, 'slug' => 'demo-' . Str::slug($n), 'sort_order' => 50 + $i, 'is_active' => 1, 'approval_status' => 'approved',
                    'created_at' => $this->ts($this->start - 90 * 86400), 'updated_at' => $now,
                ]);
                $this->counts['categories'] = ($this->counts['categories'] ?? 0) + 1;
            }
            $cats[$n] = $id;
        }
        $brands = [];
        foreach (['Xiaomi', 'Anker', 'Baseus', 'Walton', 'Miyako', 'Lakme', 'Garnier', 'Pran', 'Radhuni', 'Deshi Tantu', 'Little Star'] as $i => $b) {
            $id = DB::table('brands')->where('name', $b)->value('id');
            if (! $id) {
                $id = DB::table('brands')->insertGetId(['name' => $b, 'slug' => 'demo-' . Str::slug($b), 'is_active' => 1, 'sort_order' => $i, 'created_at' => $now, 'updated_at' => $now]);
                $this->counts['brands'] = ($this->counts['brands'] ?? 0) + 1;
            }
            $brands[$b] = $id;
        }

        // [name, category, brand, price, sale, popularity, perishable, variants]
        $list = [
            ["Men's Cotton Panjabi", 'Fashion', 'Deshi Tantu', 1650, 1450, 5, 0, ['M', 'L', 'XL', 'XXL']],
            ["Women's Lawn Three Piece", 'Fashion', 'Deshi Tantu', 2200, 1890, 5, 0, ['Free size']],
            ['Dhakai Jamdani Saree', 'Fashion', 'Deshi Tantu', 7800, null, 0.05, 0, null],
            ["Men's Polo Shirt", 'Fashion', null, 950, null, 3, 0, ['M', 'L', 'XL']],
            ["Men's Slim Fit Denim Jeans", 'Fashion', null, 1450, 1290, 2.5, 0, ['30', '32', '34', '36']],
            ['Girls Party Frock', 'Fashion', null, 890, null, 1.5, 0, ['2-3Y', '4-5Y', '6-7Y']],
            ['Georgette Hijab', 'Fashion', null, 350, null, 3, 0, ['Black', 'Navy', 'Maroon']],
            ['Leather Belt for Men', 'Fashion', null, 650, null, 1.2, 0, null],
            ['Casual Sneakers', 'Fashion', null, 2850, 2490, 1.8, 0, ['40', '41', '42', '43']],
            ['Ladies Flat Sandal', 'Fashion', null, 1250, null, 1.4, 0, ['36', '37', '38', '39']],
            ['Premium Check Lungi', 'Fashion', null, 550, null, 1.5, 0, null],
            ['Matte Lipstick', 'Beauty', 'Lakme', 650, 590, 3, 1, ['Red', 'Nude', 'Pink']],
            ['Men Oil Control Face Wash 100ml', 'Beauty', 'Garnier', 320, null, 3.5, 1, null],
            ['Sunscreen SPF 50 PA+++', 'Beauty', null, 890, null, 2.5, 1, null],
            ['Aloe Vera Soothing Gel', 'Beauty', null, 450, null, 2, 1, null],
            ['Coconut Hair Oil 200ml', 'Beauty', null, 250, null, 2.2, 1, null],
            ['Vitamin C Face Serum', 'Beauty', 'Garnier', 1250, 990, 2.4, 1, null],
            ['Eye Kajal', 'Beauty', 'Lakme', 280, null, 2, 1, null],
            ['Body Lotion 400ml', 'Beauty', null, 520, null, 1.6, 1, null],
            ['Power Bank 20000mAh', 'Electronics', 'Xiaomi', 2450, 2290, 3.5, 0, null],
            ['65W USB-C Fast Charger', 'Electronics', 'Anker', 1850, null, 2.2, 0, null],
            ['Type-C Braided Cable 1m', 'Electronics', 'Baseus', 350, null, 4, 0, null],
            ['Smart Watch Pro', 'Electronics', 'Xiaomi', 3200, 2799, 3, 0, ['Black', 'Silver']],
            ['Portable Bluetooth Speaker', 'Electronics', 'Anker', 1850, null, 1.6, 0, null],
            ['Neckband Bluetooth Earphone', 'Electronics', 'Baseus', 1150, 990, 3, 0, null],
            ['Silicone Phone Cover', 'Electronics', null, 250, null, 2.5, 0, ['iPhone 13', 'Samsung A54', 'Redmi Note 12']],
            ['LED Ring Light 10 inch', 'Electronics', null, 990, null, 1.2, 0, null],
            ['Wireless Mouse', 'Electronics', 'Baseus', 650, null, 1.4, 0, null],
            ['Mechanical Keyboard', 'Electronics', null, 4500, null, 0.05, 0, null],
            ['Rice Cooker 2.8L', 'Home & Living', 'Miyako', 3450, 3190, 1.8, 0, null],
            ['Blender 3-in-1', 'Home & Living', 'Walton', 2950, null, 1.5, 0, null],
            ['Non-stick Fry Pan 26cm', 'Home & Living', null, 1250, null, 1.8, 0, null],
            ['Electric Kettle 1.8L', 'Home & Living', 'Walton', 1350, 1199, 2, 0, null],
            ['Cotton Bedsheet Set', 'Home & Living', null, 1650, null, 1.6, 0, ['Double', 'King']],
            ['Blackout Curtain', 'Home & Living', null, 1150, null, 0.9, 0, null],
            ['Pressure Cooker 5L', 'Home & Living', 'Miyako', 2650, null, 1, 0, null],
            ['Steel Water Bottle 1L', 'Home & Living', null, 450, null, 2.2, 0, null],
            ['Wooden Wall Clock', 'Home & Living', null, 850, null, 0.05, 0, null],
            ['Sundarban Honey 500g', 'Grocery', null, 650, null, 3.5, 1, null],
            ['Turmeric Powder 200g', 'Grocery', 'Radhuni', 150, null, 2.5, 1, null],
            ['Pure Cow Ghee 400g', 'Grocery', 'Pran', 780, null, 2.5, 1, null],
            ['Mustard Oil 1L', 'Grocery', 'Radhuni', 320, null, 2.2, 1, null],
            ['Chinigura Rice 5kg', 'Grocery', 'Pran', 750, null, 2, 1, null],
            ['Ajwa Dates 500g', 'Grocery', null, 1450, 1290, 1.6, 1, null],
            ['Green Tea 100 Bags', 'Grocery', null, 420, null, 1.4, 1, null],
            ['Almonds 250g', 'Grocery', null, 590, null, 1.5, 1, null],
            ['Baby Diaper M 60pcs', 'Baby Care', 'Little Star', 1850, 1690, 2.8, 1, ['S', 'M', 'L']],
            ['Baby Lotion 200ml', 'Baby Care', 'Little Star', 380, null, 1.8, 1, null],
            ['Anti-colic Feeding Bottle', 'Baby Care', 'Little Star', 450, null, 1.4, 0, null],
            ['Baby Wipes 80pcs', 'Baby Care', 'Little Star', 220, null, 2.4, 1, null],
            ['Baby Shampoo 200ml', 'Baby Care', 'Little Star', 350, null, 1.2, 1, null],
            ['English Willow Cricket Bat', 'Sports', null, 2450, null, 0.8, 0, null],
            ['Football Size 5', 'Sports', null, 1150, null, 1, 0, null],
            ['Himu Samagra (Hardcover)', 'Books', null, 850, 720, 1, 0, null],
            ['Programming in C (Bangla)', 'Books', null, 450, null, 0.8, 0, null],
        ];
        $rows = [];
        $meta = [];
        foreach ($list as $i => [$name, $cat, $brand, $price, $sale, $pop, $per, $variants]) {
            $sku = 'DEMO-' . str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT);
            // 7 products launched during the period, the rest before it
            $launch = in_array($i, [8, 16, 22, 26, 43, 46, 53], true)
                ? $this->start + (int) ($this->between(0.15, 0.7) * $this->days) * 86400
                : $this->start - mt_rand(20, 200) * 86400;
            $threshold = $this->pick([5, 5, 5, 10, 10, 15]);
            $rows[] = [
                'type' => 'simple', 'category_id' => $cats[$cat], 'brand_id' => $brand ? $brands[$brand] : null,
                'name' => $name, 'slug' => 'demo-' . Str::slug($name), 'sku' => $sku,
                'short_description' => "{$name} (demo product)", 'price' => $price, 'sale_price' => $sale,
                'stock' => 0, 'low_stock_threshold' => $threshold, 'is_active' => $i === 37 ? 0 : 1,
                'approval_status' => 'approved', 'created_at' => $this->ts($launch), 'updated_at' => $now,
            ];
            $meta[$sku] = ['name' => $name, 'cat' => $cat, 'price' => $price, 'sale' => $sale, 'perishable' => (bool) $per,
                'variants' => $variants, 'launch' => $launch, 'threshold' => $threshold,
                'w' => $pop * exp(0.35 * $this->gauss()), 'demo' => true];
        }
        $this->ins('products', $rows);
        foreach (DB::table('products')->where('sku', 'like', 'DEMO-%')->get(['id', 'sku', 'category_id', 'brand_id']) as $p) {
            $this->products[$p->id] = $meta[$p->sku] + ['id' => $p->id, 'category_id' => $p->category_id, 'brand_id' => $p->brand_id];
        }

        // the shop's own products take part in orders too (rarely when they are expensive)
        foreach (DB::table('products')->where(fn ($q) => $q->where('sku', 'not like', 'DEMO-%')->orWhereNull('sku'))->where('is_active', 1)
            ->get(['id', 'name', 'price', 'sale_price', 'category_id', 'brand_id']) as $p) {
            $eff = (float) ($p->sale_price ?: $p->price);
            $this->products[$p->id] = ['id' => $p->id, 'name' => $p->name, 'cat' => null, 'price' => (float) $p->price, 'sale' => $p->sale_price ? (float) $p->sale_price : null,
                'perishable' => false, 'variants' => null, 'launch' => $this->start - 86400, 'threshold' => 5,
                'w' => $eff > 20000 ? 0.03 : ($eff > 8000 ? 0.15 : 0.6), 'demo' => false,
                'category_id' => $p->category_id, 'brand_id' => $p->brand_id];
        }

        // price history: about 150 changes, built backwards from today's price
        $hist = [];
        $demoIds = array_keys(array_filter($this->products, fn ($p) => $p['demo']));
        $extra = array_flip(array_slice($this->shuffled($demoIds), 0, 18));
        foreach ($demoIds as $id) {
            $p = &$this->products[$id];
            $k = mt_rand(1, 4) + (isset($extra[$id]) ? 1 : 0);
            $from = max($p['launch'], $this->start);
            $times = [];
            for ($j = 0; $j < $k; $j++) {
                $times[] = mt_rand($from + 86400, $this->now - 86400);
            }
            sort($times);
            $state = [(float) $p['price'], $p['sale'] !== null ? (float) $p['sale'] : null];
            $changes = [];
            for ($j = $k - 1; $j >= 0; $j--) {
                [$np, $ns] = $state;
                $op = $this->chance(0.6) ? max(150, round($np * $this->between(0.85, 1.08) / 10) * 10) : $np;
                $os = $this->chance(0.5) ? ($ns === null ? round($op * $this->between(0.82, 0.93) / 10) * 10 : null) : ($ns !== null && $ns >= $op ? null : $ns);
                if ($op == $np && $os === $ns) {
                    $os = $ns === null ? round($op * 0.9 / 10) * 10 : null;
                }
                $changes[$j] = ['t' => $times[$j], 'old' => [$op, $os], 'new' => [$np, $ns]];
                $hist[] = ['product_id' => $id, 'old_price' => $op, 'new_price' => $np, 'old_sale_price' => $os, 'new_sale_price' => $ns,
                    'changed_by' => $this->staffId(), 'created_at' => $this->ts($times[$j])];
                $state = [$op, $os];
            }
            ksort($changes);
            $p['changes'] = array_values($changes);
            unset($p);
        }
        usort($hist, fn ($a, $b) => strcmp($a['created_at'], $b['created_at']));
        $this->ins('product_price_histories', $hist);

        // buying cost for ~85% of the demo products
        $costRows = [];
        foreach ($demoIds as $i => $id) {
            if ($i % 7 === 3) {                 // 8 of 55 without a cost price
                $this->products[$id]['cost'] = null;
                continue;
            }
            $cost = round($this->products[$id]['price'] * $this->between(0.45, 0.75));
            $this->products[$id]['cost'] = $cost;
            $costRows[] = ['product_id' => $id, 'cost_price' => $cost, 'updated_by' => $this->managerId, 'created_at' => $this->ts($this->start), 'updated_at' => $now];
        }
        $this->ins('product_costs', $costRows);
        foreach ($this->products as $id => $p) {
            $this->products[$id]['cost'] ??= null;
        }
    }

    private function shuffled(array $a): array
    {
        for ($i = count($a) - 1; $i > 0; $i--) {
            $j = mt_rand(0, $i);
            [$a[$i], $a[$j]] = [$a[$j], $a[$i]];
        }

        return $a;
    }

    /** [price, sale price] of a product at a moment. */
    private function priceAt(int $pid, int $t): array
    {
        $p = $this->products[$pid];
        if (empty($p['changes'])) {
            return [$p['price'], $p['sale']];
        }
        $state = $p['changes'][0]['old'];
        foreach ($p['changes'] as $c) {
            if ($c['t'] <= $t) {
                $state = $c['new'];
            }
        }

        return $state;
    }

    private function landingPages(): void
    {
        $now = $this->ts($this->now);
        $bySku = [];
        foreach ($this->products as $p) {
            $bySku[$p['name']] = $p['id'];
        }
        $defs = [
            ['Sundarban Honey Special Offer', 'demo-sundarban-honey', 'Sundarban Honey 500g', 20],
            ['Smart Watch Mega Deal', 'demo-smart-watch-deal', 'Smart Watch Pro', 0.45],
            ['Eid Panjabi Collection', 'demo-eid-panjabi', "Men's Cotton Panjabi", 0.25],
        ];
        $rows = [];
        foreach ($defs as [$title, $slug, $product, $when]) {
            $created = $when > 1 ? $this->start + (int) $when * 86400 : $this->start + (int) ($when * $this->days) * 86400;
            $pid = $bySku[$product];
            $created = max($created, $this->products[$pid]['launch'] + 86400);
            $rows[] = ['title' => $title, 'slug' => $slug, 'product_id' => $pid, 'status' => 'published', 'hero_heading' => $title,
                'hero_subheading' => 'সারা বাংলাদেশে ক্যাশ অন ডেলিভারি', 'order_button_text' => 'অর্ডার করুন', 'theme' => 'classic',
                'thank_you_heading' => 'ধন্যবাদ!', 'views_count' => 0, 'created_at' => $this->ts($created), 'updated_at' => $now];
            $this->landing[$slug] = ['product' => $pid, 'from' => $created];
        }
        $this->ins('landing_pages', $rows);
        foreach (DB::table('landing_pages')->where('slug', 'like', 'demo-%')->pluck('id', 'slug') as $slug => $id) {
            $this->landing[$slug]['id'] = $id;
            $this->landing[$slug]['slug'] = $slug;
        }
    }

    private function makeCoupons(): void
    {
        $now = $this->ts($this->now);
        $defs = [
            // code, type, value, min, from, to (epoch), max_uses
            ['DEMOWELCOME10', 'percentage', 10, 0, $this->start, null, null],
            ['DEMO100', 'fixed', 100, 1000, $this->start, null, null],
            ['DEMOEID15', 'percentage', 15, 1500, $this->at('2026-02-15'), $this->at('2026-03-21'), 400],
            ['DEMOADHA200', 'fixed', 200, 2500, $this->at('2026-05-10'), $this->at('2026-05-28'), 150],
            ['DEMOBOISHAKH', 'percentage', 12, 800, $this->at('2026-04-05'), $this->at('2026-04-16'), 200],
            ['DEMOWINTER', 'percentage', 8, 1200, $this->at('2025-12-01'), $this->at('2027-01-31'), null],
        ];
        $rows = [];
        foreach ($defs as [$code, $type, $value, $min, $from, $to, $max]) {
            $this->coupons[$code] = compact('type', 'value', 'min', 'from', 'to') + ['used' => 0, 'seasonal' => $to !== null];
            $rows[] = ['code' => $code, 'type' => $type, 'value' => $value, 'min_order_amount' => $min, 'max_uses' => $max, 'used_count' => 0,
                'expires_at' => $to ? $this->ts($to) : null, 'is_active' => 1, 'created_at' => $this->ts(max($this->start, $from - 86400)), 'updated_at' => $now];
        }
        $this->ins('coupons', $rows);
    }

    // â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ orders

    /** How many orders each day gets, their times and channels, and who places each one. */
    private function planOrders(): void
    {
        $target = 3500;
        $sum = array_sum($this->dayW);
        $times = [];
        foreach ($this->dayW as $d => $w) {
            $exp = $target * $w / $sum;
            $n = (int) floor($exp) + ($this->chance($exp - floor($exp)) ? 1 : 0);
            for ($i = 0; $i < $n; $i++) {
                $t = $this->start + $d * 86400 + $this->hourOfDay();
                if ($t < $this->now) {
                    $times[] = $t;
                }
            }
        }
        sort($times);
        $M = count($times);

        // customers: 360 registered + 250 guests who order; first orders spread over time
        $nReg = 360;
        $nGuest = 250;
        $nId = $nReg + $nGuest;
        $firsts = array_flip(array_merge([0], array_slice($this->shuffled(range(1, $M - 1)), 0, $nId - 1)));
        $kinds = $this->shuffled(array_merge(array_fill(0, $nReg, 'reg'), array_fill(0, $nGuest, 'guest')));
        $districts = $this->districtWeights();
        foreach ($times as $i => $t) {
            if (isset($firsts[$i]) && $kinds) {
                $idn = $this->newIdentity(array_pop($kinds), $t, $districts);
            } else {
                $w = [];
                foreach ($this->identities as $k => $c) {
                    if ($c['churn'] > $t && $c['first'] < $t - 3600) {
                        // habit grows with each order, but nobody orders without limit
                        $w[$k] = $c['loyal'] * ($c['kind'] === 'guest' ? 0.5 : 1) * (1 + 0.1 * min($c['n'], 10)) * max(0.05, 1 - $c['n'] / 45);
                    }
                }
                $idn = $w ? $this->pickW($w) : ($kinds ? $this->newIdentity(array_pop($kinds), $t, $districts) : mt_rand(0, count($this->identities) - 1));
            }
            $this->identities[$idn]['n']++;
            $this->identities[$idn]['last'] = $t;
            $this->orders[$i] = ['t' => $t, 'idn' => $idn];
        }
    }

    private function districtWeights(): array
    {
        $w = ['Dhaka' => 40, 'Chattogram' => 9, 'Gazipur' => 6, 'Narayanganj' => 4.5, 'Sylhet' => 3.5, 'Cumilla' => 3, 'Rajshahi' => 2.5,
            'Khulna' => 2.5, 'Bogura' => 2, 'Rangpur' => 2, 'Mymensingh' => 2, 'Barishal' => 2];
        $others = array_values(array_diff(BdGeo::districts(), array_keys($w)));
        foreach (array_slice($this->shuffled($others), 0, 32) as $d) {
            $w[$d] = $this->between(0.3, 1.1);
        }

        return $w;
    }

    private function newIdentity(string $kind, int $t, array $districts): int
    {
        static $male = ['Rahim', 'Karim', 'Hasan', 'Rafiq', 'Sakib', 'Tanvir', 'Imran', 'Arif', 'Mahmud', 'Shakil', 'Jahid', 'Rubel', 'Sohel', 'Fahim', 'Nayeem', 'Riyad', 'Masud', 'Habib', 'Asif', 'Shuvo', 'Rasel', 'Mamun', 'Kamrul', 'Faisal', 'Ridoy', 'Sajib', 'Alamgir', 'Monir', 'Tareq', 'Mehedi'];
        static $female = ['Fatema', 'Ayesha', 'Nusrat', 'Sadia', 'Farzana', 'Tania', 'Sumaiya', 'Jannat', 'Mim', 'Rumana', 'Shirin', 'Nasrin', 'Taslima', 'Moumita', 'Sharmin', 'Lamia', 'Afroza', 'Rokeya', 'Tasnim', 'Mahiya', 'Sabrina', 'Shathi', 'Popy', 'Munni'];
        static $last = ['Ahmed', 'Hossain', 'Islam', 'Rahman', 'Khan', 'Chowdhury', 'Akter', 'Uddin', 'Alam', 'Haque', 'Miah', 'Sarkar', 'Begum', 'Sheikh', 'Talukder', 'Bhuiyan', 'Mollah', 'Siddique', 'Das', 'Roy'];
        static $areas = ['Mirpur', 'Dhanmondi', 'Uttara', 'Mohammadpur', 'Gulshan', 'Banani', 'Badda', 'Bashundhara', 'Motijheel', 'Jatrabari', 'Khilgaon', 'Tejgaon', 'Rampura', 'Malibagh', 'Shyamoli', 'Keraniganj', 'Lalbagh', 'Wari'];
        $female_ = $this->chance(0.48);
        $first = $this->pick($female_ ? $female : $male);
        $lastName = $this->pick($last);
        if ($female_ && $lastName === 'Miah') {
            $lastName = 'Akter';
        }
        $district = $this->pickW($districts);
        $city = $district === 'Dhaka' ? $this->pick($areas) : ($this->chance(0.7) ? $district : $district . ' Sadar');
        $id = count($this->identities);
        $this->identities[$id] = [
            'kind' => $kind, 'name' => "{$first} {$lastName}", 'gender' => $female_ ? 'female' : 'male', 'phone' => $this->phone(),
            'district' => $district, 'city' => $city,
            'address' => 'House ' . mt_rand(1, 120) . ', Road ' . mt_rand(1, 30) . ', ' . $city . ($district === 'Dhaka' ? ', Dhaka' : ''),
            'first' => $t, 'last' => $t, 'n' => 0,
            // one-timers, casual buyers and a loyal core (who place most repeat orders)
            'loyal' => match ($this->pickW(['once' => 45, 'casual' => 40, 'loyal' => 15])) {
                'once' => 0.03, 'casual' => exp(0.5 * $this->gauss()), 'loyal' => 3 * exp(0.5 * $this->gauss()),
            },
            'churn' => $this->chance(0.38) ? $t + (int) ($this->between(5, 150) * 86400) : PHP_INT_MAX,
            'user_id' => null,
        ];

        return $id;
    }

    private function customers(): void
    {
        $rows = [];
        $n = 0;
        $byEmail = [];
        foreach ($this->identities as $k => $c) {
            if ($c['kind'] !== 'reg') {
                continue;
            }
            $email = Str::slug($c['name'], '.') . '.' . (++$n) . '@demo.test';
            $created = max($this->start - 120 * 86400, $c['first'] - mt_rand(600, 20 * 86400));
            $rows[] = $this->userRow($c['name'], $email, 'customer', $c['phone'], $c['gender'], $this->ts($created), $this->ts($c['last']));
            $byEmail[$email] = $k;
            $this->identities[$k]['created'] = $created;
        }
        // 40 who signed up but never ordered
        for ($i = 0; $i < 40; $i++) {
            $idn = $this->newIdentity('reg', $this->randomMoment($this->start), ['Dhaka' => 3, 'Chattogram' => 1, 'Gazipur' => 1]);
            $c = $this->identities[$idn];
            $email = Str::slug($c['name'], '.') . '.' . (++$n) . '@demo.test';
            $rows[] = $this->userRow($c['name'], $email, 'customer', $c['phone'], $c['gender'], $this->ts($c['first']), $this->ts($c['first']));
            $byEmail[$email] = $idn;
            $this->identities[$idn]['created'] = $c['first'];
            $this->identities[$idn]['churn'] = 0; // never orders
        }
        $this->ins('users', $rows);
        foreach (DB::table('users')->where('email', 'like', '%@demo.test')->where('role', 'customer')->pluck('id', 'email') as $email => $id) {
            $this->identities[$byEmail[$email]]['user_id'] = $id;
        }
    }

    /** Items, money, status timeline, payment for every planned order. */
    private function buildOrders(): void
    {
        $couriers = ['Steadfast' => 40, 'Pathao' => 28, 'RedX' => 18, 'Paperfly' => 9, 'eCourier' => 3, 'Own Delivery' => 2];
        $reasons = array_values(array_diff(OrderFulfillment::CANCEL_REASONS, ['Customer did not receive']));
        $reasonW = [12, 8, 4, 2, 3, 4, 2, 1]; // aligned with $reasons
        $near = ['Gazipur', 'Narayanganj', 'Munshiganj', 'Narsingdi', 'Manikganj'];
        $landingSlugs = array_keys($this->landing);

        foreach ($this->orders as $i => &$o) {
            $t = $o['t'];
            $c = $this->identities[$o['idn']];
            $age = ($this->now - $t) / 86400;

            // channel
            $lps = array_values(array_filter($landingSlugs, fn ($s) => $this->landing[$s]['from'] <= $t));
            $x = $this->r();
            $o['channel'] = $x < 0.12 ? 'phone' : ($x < 0.28 && $lps ? 'landing' : 'web');
            $o['lp'] = $o['channel'] === 'landing' ? $this->landing[$this->pick($lps)] : null;
            $o['created_by'] = $o['channel'] === 'phone' ? $this->staffId() : null;

            // items
            $items = [];
            if ($o['lp']) {
                $pid = $o['lp']['product'];
                $items[] = $this->item($pid, $t, $this->pickW([1 => 70, 2 => 22, 3 => 8]));
            } else {
                $n = $this->pickW([1 => 50, 2 => 28, 3 => 15, 4 => 7]);
                $w = [];
                foreach ($this->products as $pid => $p) {
                    if ($p['launch'] <= $t) {
                        $w[$pid] = $p['w'] * ($p['cat'] === 'Fashion' && $this->dayFactorEid($t) ? 1.8 : 1);
                    }
                }
                for ($k = 0; $k < $n && $w; $k++) {
                    $pid = $this->pickW($w);
                    unset($w[$pid]);
                    $items[] = $this->item($pid, $t, $this->pickW([1 => 75, 2 => 18, 3 => 7]));
                }
            }
            $subtotal = round(array_sum(array_column($items, 'subtotal')), 2);

            // coupon
            $discount = 0.0;
            $code = null;
            $valid = array_filter($this->coupons, fn ($cp) => $cp['from'] <= $t && ($cp['to'] === null || $cp['to'] >= $t) && $subtotal >= $cp['min']);
            if ($valid) {
                $seasonal = array_filter($valid, fn ($cp) => $cp['seasonal'] && $cp['to'] < $this->at('2027-01-01'));
                $p = $seasonal ? 0.3 : 0.09;
                if ($this->chance($p)) {
                    $code = array_rand($seasonal && $this->chance(0.8) ? $seasonal : $valid);
                    $cp = $this->coupons[$code];
                    $discount = $cp['type'] === 'percentage' ? round($subtotal * $cp['value'] / 100) : min($subtotal, (float) $cp['value']);
                }
            }
            $zone = $c['district'] === 'Dhaka' ? 'dhaka' : 'outside_dhaka';
            $shipping = $subtotal - $discount >= 5000 ? 0.0 : ($zone === 'dhaka' ? 60.0 : 120.0);
            $tax = $this->chance(0.1) ? round(($subtotal - $discount) * 0.05, 2) : 0.0;
            $total = round($subtotal - $discount + $shipping + $tax, 2);

            // payment method
            $pm = $o['channel'] === 'phone' ? $this->pickW(['cod' => 90, 'bkash' => 8, 'nagad' => 2])
                : ($o['channel'] === 'landing' ? $this->pickW(['cod' => 85, 'bkash' => 10, 'nagad' => 5])
                    : $this->pickW(['cod' => 66, 'bkash' => 21, 'nagad' => 8, 'rocket' => 5]));
            $online = $pm !== 'cod';

            // intended final status by age
            $st = $age < 3 ? ['pending' => 40, 'processing' => 35, 'shipped' => 15, 'cancelled' => 10]
                : ($age < 14 ? ['pending' => 8, 'processing' => 14, 'shipped' => 40, 'delivered' => 28, 'cancelled' => 10]
                    : ($age < 60 ? ['pending' => 4, 'processing' => 5, 'shipped' => 7, 'delivered' => 63, 'cancelled' => 16, 'refunded' => 5]
                        : ['pending' => 3.5, 'processing' => 3.5, 'shipped' => 3.5, 'delivered' => 65, 'cancelled' => 19, 'refunded' => 5.5]));
            $final = $this->pickW($st);
            $failed = $final === 'cancelled' && $this->chance(0.17);
            $refundAfterDelivery = $final === 'refunded' && (! $online || $this->chance(0.6));

            // timeline
            $ev = [['pending', $t, $o['created_by']]];
            $confirmed = $shipped = $delivered = $cancelled = null;
            $reason = null;
            $hrs = fn (float $a, float $b) => (int) ($this->between($a, $b) * 3600);
            $deliveryDays = $c['district'] === 'Dhaka' ? $this->between(0.6, 2) : (in_array($c['district'], $near, true) ? $this->between(1, 3) : $this->between(2, 6));
            $staff = $this->staffId();
            $reach = match (true) {
                $final === 'pending' => 0,
                $final === 'processing' => 1,
                $final === 'shipped' => 2,
                $final === 'delivered' => 3,
                $final === 'cancelled' => $failed ? 2 : ($this->chance(0.4) ? 1 : 0),
                $final === 'refunded' => $refundAfterDelivery ? 3 : 1,
            };
            if ($reach >= 1) {
                $confirmed = $t + ($o['channel'] === 'phone' ? mt_rand(30, 600) : $hrs(0.2, 20));
            }
            if ($reach >= 2 && $confirmed) {
                $shipped = $confirmed + $hrs(3, 36);
            }
            if ($reach >= 3 && $shipped) {
                $delivered = $shipped + (int) ($deliveryDays * 86400);
            }
            // nothing may happen after now: stop at the last stage reached
            foreach (['confirmed', 'shipped', 'delivered'] as $stage) {
                if ($$stage !== null && $$stage > $this->now) {
                    if ($stage === 'confirmed') {
                        $confirmed = $shipped = $delivered = null;
                    } elseif ($stage === 'shipped') {
                        $shipped = $delivered = null;
                    } else {
                        $delivered = null;
                    }
                    $final = ['confirmed' => 'pending', 'shipped' => 'processing', 'delivered' => 'shipped'][$stage];
                    $failed = $refundAfterDelivery = false;
                    break;
                }
            }
            if ($final === 'cancelled') {
                $base = $shipped ?? $confirmed ?? $t;
                $cancelled = $base + ($failed ? (int) ($this->between(3, 8) * 86400) : $hrs(0.5, 48));
                $reason = $failed ? 'Customer did not receive' : $reasons[$this->pickW($reasonW)];
            } elseif ($final === 'refunded') {
                $base = $delivered ?? $confirmed ?? $t;
                $cancelled = $base + ($delivered ? (int) ($this->between(2, 10) * 86400) : $hrs(2, 48));
            }
            if ($cancelled !== null && $cancelled > $this->now) {
                $cancelled = null;
                $reason = null;
                $final = $delivered ? 'delivered' : ($shipped ? 'shipped' : ($confirmed ? 'processing' : 'pending'));
                $failed = false;
            }
            if ($confirmed) {
                $ev[] = ['processing', $confirmed, $o['channel'] === 'phone' ? $o['created_by'] : $staff];
            }
            if ($shipped) {
                $ev[] = ['shipped', $shipped, $staff];
            }
            if ($delivered) {
                $ev[] = ['delivered', $delivered, $this->chance(0.5) ? $staff : null];
            }
            if ($cancelled) {
                $ev[] = [$final, $cancelled, $this->chance(0.75) ? $this->staffId() : null];
            }

            // payment status
            $ps = match (true) {
                $final === 'refunded' => 'refunded',
                ! $online && $final === 'delivered' => 'paid',
                ! $online && $final === 'cancelled' => $this->chance(0.2) ? 'failed' : 'pending',
                ! $online => 'pending',
                $final === 'cancelled' => $this->chance(0.5) ? 'failed' : 'refunded',
                $final === 'pending' => $this->chance(0.5) ? 'pending' : 'paid',
                default => 'paid',
            };

            $courier = $shipped ? $this->pickW($c['district'] === 'Dhaka' ? $couriers : array_diff_key($couriers, ['Own Delivery' => 1])) : null;
            $o += [
                'number' => 'DEMO-' . str_pad((string) ($i + 1), 6, '0', STR_PAD_LEFT),
                'items' => $items, 'subtotal' => $subtotal, 'discount' => (float) $discount, 'shipping' => $shipping, 'tax' => $tax, 'total' => $total,
                'coupon' => $code, 'pm' => $pm, 'ps' => $ps, 'status' => $final, 'zone' => $zone, 'events' => $ev,
                'confirmed' => $confirmed, 'shipped' => $shipped, 'delivered' => $delivered, 'cancelled' => $cancelled, 'reason' => $reason,
                'courier' => $courier, 'failed' => $failed, 'refund_after_delivery' => $refundAfterDelivery && $delivered !== null,
                'device' => $this->pickW(['Mobile' => 78, 'Desktop' => 17, 'Tablet' => 5]),
            ];
            if ($code && ! in_array($final, ['cancelled', 'refunded'], true)) {
                $this->coupons[$code]['used']++;
            }
        }
        unset($o);
    }

    private function dayFactorEid(int $t): bool
    {
        $d = $this->localDate($t);

        return ($d >= '2026-02-25' && $d <= '2026-03-19') || ($d >= '2026-05-15' && $d <= '2026-05-26');
    }

    private function item(int $pid, int $t, int $qty): array
    {
        $p = $this->products[$pid];
        [$price, $sale] = $this->priceAt($pid, $t);
        $unit = (float) ($sale ?: $price);

        return ['product_id' => $pid, 'name' => $p['name'], 'variant' => $p['variants'] ? $this->pick($p['variants']) : null,
            'price' => $unit, 'quantity' => $qty, 'subtotal' => round($unit * $qty, 2)];
    }

    private function insertOrders(): void
    {
        $uas = [
            'Mobile' => 'Mozilla/5.0 (Linux; Android 13; SM-A145F) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Mobile Safari/537.36',
            'Desktop' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36',
            'Tablet' => 'Mozilla/5.0 (iPad; CPU OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1',
        ];
        $rows = [];
        foreach ($this->orders as $i => &$o) {
            $c = $this->identities[$o['idn']];
            $o['user_id'] = $c['user_id'];
            $o['visitor_key'] = $o['channel'] === 'phone' ? null : 'demo-' . $this->hex(32);
            $last = max(array_column($o['events'], 1));
            $rows[] = [
                'user_id' => $c['user_id'], 'landing_page_id' => $o['lp']['id'] ?? null,
                'source' => $o['channel'] === 'phone' ? 'phone' : 'web', 'created_by' => $o['created_by'],
                'guest_token' => $c['user_id'] ? null : hash('sha256', 'demo-guest-' . $i . '-' . mt_rand()),
                'order_number' => $o['number'], 'status' => $o['status'],
                'delivered_at' => $o['delivered'] ? $this->ts($o['delivered']) : null,
                'subtotal' => $o['subtotal'], 'discount' => $o['discount'], 'shipping' => $o['shipping'], 'tax' => $o['tax'], 'total' => $o['total'],
                'coupon_code' => $o['coupon'], 'payment_method' => $o['pm'], 'payment_status' => $o['ps'], 'payment_charge' => 0,
                'shipping_name' => $c['name'], 'shipping_phone' => $c['phone'], 'shipping_address' => $c['address'],
                'shipping_city' => $c['city'], 'shipping_zone' => $o['zone'], 'shipping_state' => $c['district'], 'shipping_country' => 'Bangladesh',
                'inventory_released_at' => in_array($o['status'], ['cancelled', 'refunded'], true) ? $this->ts($o['cancelled']) : null,
                'created_at' => $this->ts($o['t']), 'updated_at' => $this->ts($last),
                'ip_address' => $o['channel'] === 'phone' ? null : '103.' . mt_rand(4, 250) . '.' . mt_rand(0, 255) . '.' . mt_rand(1, 254),
                'user_agent' => $o['channel'] === 'phone' ? null : $uas[$o['device']], 'visitor_id' => $o['visitor_key'],
            ];
        }
        unset($o);
        $this->ins('orders', $rows);
        $ids = DB::table('orders')->where('order_number', 'like', 'DEMO-%')->pluck('id', 'order_number');
        foreach ($this->orders as &$o) {
            $o['id'] = $ids[$o['number']];
        }
        unset($o);

        // items
        $rows = [];
        foreach ($this->orders as $o) {
            foreach ($o['items'] as $it) {
                $rows[] = ['order_id' => $o['id'], 'product_id' => $it['product_id'], 'product_name' => $it['name'], 'variant_label' => $it['variant'],
                    'price' => $it['price'], 'quantity' => $it['quantity'], 'subtotal' => $it['subtotal'], 'created_at' => $this->ts($o['t']), 'updated_at' => $this->ts($o['t'])];
            }
        }
        $this->ins('order_items', $rows);
        $byOrder = [];
        foreach (array_chunk(array_column($this->orders, 'id'), 1000) as $chunk) {
            foreach (DB::table('order_items')->whereIn('order_id', $chunk)->orderBy('id')->get(['id', 'order_id']) as $r) {
                $byOrder[$r->order_id][] = $r->id;
            }
        }
        foreach ($this->orders as &$o) {
            foreach ($o['items'] as $k => &$it) {
                $it['id'] = $byOrder[$o['id']][$k];
            }
            unset($it);
        }
        unset($o);

        // status history + fulfillment
        $hist = [];
        $ful = [];
        foreach ($this->orders as $o) {
            $prev = null;
            foreach ($o['events'] as [$to, $at, $by]) {
                $hist[] = ['order_id' => $o['id'], 'from_status' => $prev, 'to_status' => $to, 'user_id' => $by, 'note' => null, 'created_at' => $this->ts($at)];
                $prev = $to;
            }
            $charge = null;
            $track = null;
            if ($o['courier']) {
                $charge = $o['zone'] === 'dhaka' ? $this->pick([60, 60, 70, 80]) : $this->pick([110, 120, 130, 150]);
                $track = match ($o['courier']) {
                    'Steadfast' => 'SF' . mt_rand(10000000, 99999999),
                    'Pathao' => 'DP' . gmdate('dmy', $o['shipped']) . strtoupper($this->hex(6)),
                    'RedX' => (string) mt_rand(100000000, 999999999) . mt_rand(10, 99),
                    'Paperfly' => 'PF' . mt_rand(1000000, 9999999),
                    'eCourier' => 'EC' . strtoupper($this->hex(8)),
                    default => 'OWN-' . $o['id'],
                };
            }
            $ful[] = ['order_id' => $o['id'], 'confirmed_at' => $o['confirmed'] ? $this->ts($o['confirmed']) : null,
                'shipped_at' => $o['shipped'] ? $this->ts($o['shipped']) : null, 'cancelled_at' => $o['cancelled'] ? $this->ts($o['cancelled']) : null,
                'cancel_reason' => $o['reason'], 'courier' => $o['courier'], 'tracking_number' => $track, 'courier_charge' => $charge,
                'created_at' => $this->ts($o['t']), 'updated_at' => $this->ts(max(array_column($o['events'], 1)))];
        }
        $this->ins('order_status_histories', $hist);
        $this->ins('order_fulfillments', $ful);

        foreach ($this->coupons as $code => $cp) {
            DB::table('coupons')->where('code', $code)->update(['used_count' => $cp['used']]);
        }
    }

    // â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ stock side

    /** Supplier purchases sized to the demand that follows each one. */
    private function purchases(): array
    {
        $now = $this->ts($this->now);
        $supDefs = [
            ['Nabila Fashion Wholesale', 'Nabila Traders', 'Islampur, Dhaka', ['Fashion']],
            ['Glow Cosmetics Importers', 'Glow Imports Ltd.', 'Chawkbazar, Dhaka', ['Beauty']],
            ['Digital Gadget Hub BD', 'Gadget Hub', 'Multiplan Center, Elephant Road, Dhaka', ['Electronics']],
            ['Home Essentials Traders', 'Home Essentials', 'Nawabpur, Dhaka', ['Home & Living']],
            ['Fresh Harvest Distributors', 'Fresh Harvest', 'Karwan Bazar, Dhaka', ['Grocery', 'Baby Care']],
            ['Banglabazar Books & Sports', 'BB Books', 'Banglabazar, Dhaka', ['Books', 'Sports']],
        ];
        $rows = [];
        foreach ($supDefs as $i => [$name, $company, $addr]) {
            $rows[] = ['name' => $name, 'company' => $company, 'email' => 'supplier' . ($i + 1) . '@demo.test', 'phone' => $this->phone(),
                'address' => $addr, 'city' => 'Dhaka', 'country' => 'Bangladesh', 'notes' => 'DEMO', 'is_active' => 1,
                'created_at' => $this->ts($this->start - 100 * 86400), 'updated_at' => $now];
        }
        $this->ins('suppliers', $rows);
        $supIds = DB::table('suppliers')->where('email', 'like', '%@demo.test')->orderBy('id')->pluck('id')->all();

        // demand per product per day index (orders that took stock and kept it)
        $demand = [];
        foreach ($this->orders as $o) {
            $d = (int) floor(($o['t'] - $this->start) / 86400);
            foreach ($o['items'] as $it) {
                if ($this->products[$it['product_id']]['demo']) {
                    $demand[$it['product_id']][$d] = ($demand[$it['product_id']][$d] ?? 0) + $it['quantity'];
                }
            }
        }
        $value = [];
        $prodsOf = [];
        foreach ($this->products as $pid => $p) {
            if (! $p['demo'] || ($p['cost'] === null && $pid % 2 === 0)) {
                continue;  // the shop's own products and half of the no-cost ones are never purchased
            }
            foreach ($supDefs as $s => $def) {
                if (in_array($p['cat'], $def[3], true)) {
                    $prodsOf[$s][] = $pid;
                    $value[$s] = ($value[$s] ?? 0) + array_sum($demand[$pid] ?? []) * $p['price'];
                }
            }
        }
        $totalV = array_sum($value);
        $purchases = [];
        $items = [];
        $purchaseRows = [];
        $seq = 0;
        foreach ($supDefs as $s => $def) {
            $n = max(5, (int) round(80 * ($value[$s] ?? 0) / max(1, $totalV)));
            $slots = [];
            for ($j = 0; $j < $n; $j++) {
                $slots[] = (int) round(-15 + ($this->days - 5 + 15) * $j / $n + $this->between(-4, 4));
            }
            $slots[] = $this->days - mt_rand(2, 18); // one recent order still on its way
            sort($slots);
            foreach ($slots as $j => $day) {
                $next = $slots[$j + 1] ?? $this->days + 20;
                $pdate = gmdate('Y-m-d', strtotime(gmdate('Y-m-d', $this->start + $this->off)) + $day * 86400);
                $ptime = $this->at($pdate, 11);
                if ($ptime > $this->now - 3600) {
                    continue;
                }
                $age = ($this->now - $ptime) / 86400;
                $status = $age < 21 ? $this->pickW(['ordered' => 70, 'draft' => 30]) : $this->pickW(['received' => 82, 'partial' => 11, 'cancelled' => 7]);
                $lead = mt_rand(2, 20);
                $recvTs = $ptime + $lead * 86400;
                if (in_array($status, ['received', 'partial'], true) && $recvTs > $this->now) {
                    $status = 'ordered';
                }
                $ref = 'DEMO-PO-' . str_pad((string) (++$seq), 4, '0', STR_PAD_LEFT);
                $lines = [];
                foreach ($prodsOf[$s] ?? [] as $pid) {
                    $need = 0;
                    for ($d = $day + $lead; $d < $next + 20; $d++) {
                        $need += $demand[$pid][$d] ?? 0;
                    }
                    if ($need === 0 && ! ($j === 0 && $this->chance(0.7))) {
                        continue;
                    }
                    $qty = (int) ceil($need * $this->between(1.0, 1.3)) + mt_rand(3, 12);
                    $p = $this->products[$pid];
                    $unit = $p['cost'] !== null ? round($p['cost'] * $this->between(0.96, 1.04), 2) : round($p['price'] * $this->between(0.5, 0.65), 2);
                    $recv = $status === 'received' ? $qty : ($status === 'partial' ? ($this->chance(0.5) ? $qty : (int) floor($qty * $this->between(0.4, 0.85))) : 0);
                    $lines[] = ['product_id' => $pid, 'product_name' => $p['name'], 'product_sku' => 'DEMO', 'quantity_ordered' => $qty,
                        'quantity_received' => $recv, 'unit_cost' => $unit, 'total_cost' => round($qty * $unit, 2)];
                }
                if (! $lines) {
                    continue;
                }
                $total = round(array_sum(array_column($lines, 'total_cost')), 2);
                $paid = match ($status) {
                    'received' => $age > 120 ? ($this->chance(0.93) ? $total : round($total * $this->between(0.5, 0.9))) : $this->pickW(['full' => 70, 'part' => 22, 'none' => 8]),
                    'partial' => $this->chance(0.5) ? $total : round($total * $this->between(0.3, 0.7)),
                    'ordered' => $this->chance(0.3) ? round($total * 0.3) : 0,
                    default => 0,
                };
                if ($paid === 'full') {
                    $paid = $total;
                } elseif ($paid === 'part') {
                    $paid = round($total * $this->between(0.3, 0.9));
                } elseif ($paid === 'none') {
                    $paid = 0;
                }
                $received = in_array($status, ['received', 'partial'], true) ? $recvTs : null;
                $purchases[$ref] = ['status' => $status, 'received' => $received, 'lines' => $lines];
                $rows2 = ['supplier_id' => $supIds[$s], 'reference_no' => $ref, 'status' => $status, 'total_amount' => $total, 'paid_amount' => (float) $paid,
                    'notes' => null, 'purchased_at' => $pdate, 'received_at' => $received ? $this->localDate($received) : null,
                    'created_by' => $this->staffId(), 'created_at' => $this->ts($ptime), 'updated_at' => $this->ts($received ?? $ptime)];
                $items[$ref] = $lines;
                $purchaseRows[] = $rows2;
            }
        }
        usort($purchaseRows, fn ($a, $b) => strcmp($a['created_at'], $b['created_at']));
        $this->ins('purchases', $purchaseRows);
        $pids = DB::table('purchases')->where('reference_no', 'like', 'DEMO-%')->pluck('id', 'reference_no');
        $rows = [];
        foreach ($items as $ref => $lines) {
            foreach ($lines as $l) {
                $rows[] = $l + ['purchase_id' => $pids[$ref], 'created_at' => $now, 'updated_at' => $now];
            }
        }
        $this->ins('purchase_items', $rows);

        // purchase-average cost, for the products with no cost price of their own
        $sum = [];
        foreach ($items as $lines) {
            foreach ($lines as $l) {
                if ($l['quantity_received'] > 0) {
                    $sum[$l['product_id']][0] = ($sum[$l['product_id']][0] ?? 0) + $l['unit_cost'] * $l['quantity_received'];
                    $sum[$l['product_id']][1] = ($sum[$l['product_id']][1] ?? 0) + $l['quantity_received'];
                }
            }
        }
        foreach ($sum as $pid => [$c, $q]) {
            $this->products[$pid]['avg_cost'] = round($c / $q, 2);
        }

        return $purchases;
    }

    /** The unit cost each sold item froze at sale time (as OrderItem's observer does). */
    private function itemCosts(): void
    {
        $rows = [];
        foreach ($this->orders as $o) {
            $frac = ($o['t'] - $this->start) / max(1, $this->now - $this->start);
            foreach ($o['items'] as $it) {
                $p = $this->products[$it['product_id']];
                if ($p['cost'] !== null) {
                    $rows[] = ['order_item_id' => $it['id'], 'unit_cost' => round($p['cost'] * (0.94 + 0.06 * $frac), 2), 'source' => 'product', 'created_at' => $this->ts($o['t'])];
                } elseif (isset($p['avg_cost'])) {
                    $rows[] = ['order_item_id' => $it['id'], 'unit_cost' => $p['avg_cost'], 'source' => 'purchase_avg', 'created_at' => $this->ts($o['t'])];
                }
            }
        }
        $this->ins('order_item_costs', $rows);
    }

    private function returns(): void
    {
        $reasons = ['Wrong size', 'Damaged product received', 'Product not as described', 'Wrong item delivered', 'Quality not good',
            'Changed my mind', 'Color mismatch', 'Missing parts / accessories', 'Expired or near-expiry product'];
        $rw = [20, 18, 14, 9, 14, 8, 8, 5, 4];
        $rows = [];
        $meta = [];
        $seq = 0;
        foreach ($this->orders as $k => $o) {
            if (! $o['user_id'] || ! $o['delivered']) {
                continue;
            }
            $full = $o['status'] === 'refunded' && $o['refund_after_delivery'];
            if (! $full && ! ($o['status'] === 'delivered' && $this->chance(0.045))) {
                continue;
            }
            $created = $o['delivered'] + (int) ($this->between(0.5, 6) * 86400);
            if ($full) {
                $created = min($created, $o['cancelled'] - 3600);
                $created = max($created, $o['delivered'] + 600);
                [$type, $status] = ['refund', 'completed'];
            } else {
                if ($created > $this->now) {
                    continue;
                }
                $type = $this->pickW(['exchange' => 45, 'store_credit' => 20, 'refund' => 35]);
                $status = $type === 'refund' ? $this->pickW(['pending' => 30, 'approved' => 25, 'in_progress' => 10, 'rejected' => 35])
                    : $this->pickW(['pending' => 15, 'approved' => 15, 'in_progress' => 10, 'rejected' => 20, 'completed' => 40]);
            }
            $processed = $status === 'pending' ? null : min($this->now, $created + (int) ($this->between(0.2, 4) * 86400));
            if ($full) {
                $processed = $o['cancelled'];
            }
            $num = 'DEMO-RET-' . str_pad((string) (++$seq), 5, '0', STR_PAD_LEFT);
            $rows[] = ['order_id' => $o['id'], 'user_id' => $o['user_id'], 'return_number' => $num, 'status' => $status, 'refund_type' => $type,
                'reason' => $reasons[$this->pickW($rw)], 'admin_note' => null, 'processed_by' => $processed ? $this->staffId() : null,
                'processed_at' => $processed ? $this->ts($processed) : null, 'created_at' => $this->ts($created), 'updated_at' => $this->ts($processed ?? $created)];
            $its = $full ? $o['items'] : [$this->pick($o['items'])];
            $meta[$num] = ['k' => $k, 'items' => $its, 'status' => $status, 'type' => $type, 'full' => $full, 'at' => $processed ?? $created];
        }
        $this->ins('returns', $rows);
        $ids = DB::table('returns')->where('return_number', 'like', 'DEMO-RET-%')->pluck('id', 'return_number');
        $items = [];
        $this->returnStock = [];
        foreach ($meta as $num => $m) {
            foreach ($m['items'] as $it) {
                $req = $m['full'] ? $it['quantity'] : mt_rand(1, $it['quantity']);
                $ok = in_array($m['status'], ['approved', 'in_progress', 'completed'], true) ? $req : 0;
                $items[] = ['return_id' => $ids[$num], 'product_id' => $it['product_id'], 'order_item_id' => $it['id'], 'product_name' => $it['name'],
                    'quantity_requested' => $req, 'quantity_approved' => $ok, 'created_at' => $this->ts($m['at']), 'updated_at' => $this->ts($m['at'])];
                if ($ok && $m['status'] === 'completed' && in_array($m['type'], ['refund', 'exchange'], true)) {
                    $this->returnStock[] = ['pid' => $it['product_id'], 'qty' => $ok, 't' => $m['at'], 'order' => $this->orders[$m['k']], 'item' => $it['id']];
                }
                $this->returnedQty[$it['id']] = ($this->returnedQty[$it['id']] ?? 0) + $ok;
            }
        }
        $this->ins('return_items', $items);
    }

    private array $returnStock = [];
    private array $returnedQty = [];

    /** The stock ledger: opening stock, receipts, sales, releases of cancelled orders, returns, damage. */
    private function stockLedger(array $purchases): void
    {
        $ev = [];  // [t, pid, delta, kind, extra]
        $seq = 0;
        foreach ($this->products as $pid => $p) {
            if ($p['demo']) {
                $ev[] = [max($p['launch'], $this->start - 30 * 86400), $pid, mt_rand(10, 40), 'open', [], $seq++];
            }
        }
        foreach ($purchases as $ref => $pu) {
            if (! $pu['received']) {
                continue;
            }
            foreach ($pu['lines'] as $l) {
                if ($l['quantity_received'] > 0) {
                    $ev[] = [$pu['received'] + mt_rand(0, 6 * 3600), $l['product_id'], $l['quantity_received'], 'purchase', ['ref' => $ref], $seq++];
                }
            }
        }
        foreach ($this->orders as $o) {
            foreach ($o['items'] as $it) {
                if (! $this->products[$it['product_id']]['demo']) {
                    continue;
                }
                $ev[] = [$o['t'], $it['product_id'], -$it['quantity'], 'sale', [], $seq++];
                if (in_array($o['status'], ['cancelled', 'refunded'], true)) {
                    $back = $it['quantity'] - ($this->returnedQty[$it['id']] ?? 0);
                    if ($back > 0) {
                        $ev[] = [$o['cancelled'], $it['product_id'], $back, 'release', ['order' => $o], $seq++];
                    }
                }
            }
        }
        foreach ($this->returnStock as $r) {
            if ($this->products[$r['pid']]['demo']) {
                $ev[] = [$r['t'], $r['pid'], $r['qty'], 'return', ['order' => $r['order']], $seq++];
            }
        }
        $demoIds = array_keys(array_filter($this->products, fn ($p) => $p['demo']));
        foreach ([['damage', 40], ['manual_in', 20], ['manual_out', 25]] as [$kind, $n]) {
            for ($i = 0; $i < $n; $i++) {
                $pid = $this->pick($demoIds);
                $t = $this->randomMoment(max($this->start, $this->products[$pid]['launch'] + 86400));
                $q = mt_rand(1, 5);
                $ev[] = [$t, $pid, $kind === 'manual_in' ? $q + mt_rand(0, 10) : -$q, $kind, [], $seq++];
            }
        }
        usort($ev, fn ($a, $b) => [$a[0], $a[5]] <=> [$b[0], $b[5]]);

        $stock = [];
        $rows = [];
        $add = function (int $pid, int $t, string $type, int $qty, int $before, ?int $reasonId, ?string $reason, ?array $order = null, ?string $ref = null, ?int $by = null) use (&$rows) {
            $rows[] = ['product_id' => $pid, 'product_name' => $this->products[$pid]['name'], 'product_sku' => null, 'order_id' => $order['id'] ?? null,
                'reason_id' => $reasonId, 'type' => $type, 'quantity' => $qty, 'stock_before' => $before,
                'stock_after' => $before + (in_array($type, ['damage_out', 'manual_out', 'order_out'], true) ? -$qty : $qty),
                'reference' => $ref ?? ($order['number'] ?? null), 'reason' => $reason, 'adjusted_by' => $by ?? $this->staffId(),
                'created_at' => $this->ts($t), 'updated_at' => $this->ts($t)];
        };
        foreach ($ev as [$t, $pid, $delta, $kind, $x]) {
            $s = $stock[$pid] ?? 0;
            switch ($kind) {
                case 'open':
                    $add($pid, $t, 'manual_in', $delta, $s, 1, 'Opening stock');
                    $s += $delta;
                    break;
                case 'purchase':
                    $add($pid, $t, 'purchase_in', $delta, $s, 2, 'Purchase ' . $x['ref'] . ' received', null, $x['ref']);
                    $s += $delta;
                    break;
                case 'sale':
                    if ($s + $delta < 0) {   // ran out before the next delivery: an emergency restock
                        $q = -$delta - $s + mt_rand(10, 30);
                        $add($pid, $t - 1, 'manual_in', $q, $s, 3, 'Local supplier restock');
                        $s += $q;
                    }
                    $s += $delta;
                    break;
                case 'release':
                    $add($pid, $t, 'return_in', $delta, $s, null, 'Order ' . $x['order']['status'], $x['order']);
                    $s += $delta;
                    break;
                case 'return':
                    $add($pid, $t, 'return_in', $delta, $s, 4, 'Customer returned item', $x['order']);
                    $s += $delta;
                    break;
                case 'damage':
                case 'manual_out':
                    $q = min(-$delta, $s);
                    if ($q > 0) {
                        [$rid, $why] = $kind === 'damage' ? ($this->products[$pid]['perishable'] && $this->chance(0.5) ? [6, 'Expired product'] : [5, 'Damaged in warehouse'])
                            : ($this->chance(0.5) ? [7, 'Lost / theft'] : [8, 'Internal use / sample']);
                        $add($pid, $t, $kind === 'damage' ? 'damage_out' : 'manual_out', $q, $s, $rid, $why);
                        $s -= $q;
                    }
                    break;
                case 'manual_in':
                    $add($pid, $t, 'manual_in', $delta, $s, 3, 'Supplier restock');
                    $s += $delta;
                    break;
            }
            $stock[$pid] = $s;
        }

        // today's picture: some sold out, some running low, the rest as the ledger left them
        $shuffled = $this->shuffled($demoIds);
        $targets = [];
        foreach (array_slice($shuffled, 0, 6) as $pid) {
            $targets[$pid] = 0;
        }
        foreach (array_slice($shuffled, 6, 8) as $pid) {
            $targets[$pid] = mt_rand(1, max(1, $this->products[$pid]['threshold'] - 1));
        }
        $t = $this->now - 60; // after every order, so the count lands exactly on the target
        foreach ($targets as $pid => $target) {
            $s = $stock[$pid] ?? 0;
            if ($s > $target) {
                $add($pid, $t, 'manual_out', $s - $target, $s, 1, 'Stock count correction', null, null, $this->managerId);
            } elseif ($s < $target) {
                $add($pid, $t, 'manual_in', $target - $s, $s, 1, 'Stock count correction', null, null, $this->managerId);
            }
            $stock[$pid] = $target;
        }
        usort($rows, fn ($a, $b) => strcmp($a['created_at'], $b['created_at']));
        $this->ins('stock_adjustments', $rows);

        foreach ($demoIds as $pid) {
            $this->products[$pid]['stock'] = $stock[$pid] ?? 0;
            DB::table('products')->where('id', $pid)->update(['stock' => $stock[$pid] ?? 0]);
        }
    }

    private function warehousesAndBatches(): void
    {
        $now = $this->ts($this->now);
        $this->ins('warehouses', [
            ['name' => 'Dhaka Main Warehouse', 'code' => 'DEMO-DHK', 'address' => 'Tejgaon I/A, Dhaka', 'city' => 'Dhaka', 'phone' => null, 'manager_name' => 'Rakib Hasan', 'is_active' => 1, 'sort_order' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Chattogram Hub', 'code' => 'DEMO-CTG', 'address' => 'Agrabad, Chattogram', 'city' => 'Chattogram', 'phone' => null, 'manager_name' => 'Sadia Islam', 'is_active' => 1, 'sort_order' => 2, 'created_at' => $now, 'updated_at' => $now],
        ]);
        $wh = DB::table('warehouses')->where('code', 'like', 'DEMO-%')->orderBy('id')->pluck('id', 'code');
        $ws = [];
        $batches = [];
        $perishable = [];
        foreach ($this->products as $pid => $p) {
            if (! $p['demo']) {
                continue;
            }
            $dhk = (int) round($p['stock'] * $this->between(0.6, 0.85));
            $ws[] = ['warehouse_id' => $wh['DEMO-DHK'], 'product_id' => $pid, 'stock' => $dhk, 'created_at' => $now, 'updated_at' => $now];
            $ws[] = ['warehouse_id' => $wh['DEMO-CTG'], 'product_id' => $pid, 'stock' => $p['stock'] - $dhk, 'created_at' => $now, 'updated_at' => $now];
            if ($p['perishable']) {
                $perishable[] = $pid;
            }
        }
        $this->ins('warehouse_stock', $ws);

        $today = $this->localDate($this->now);
        foreach (array_slice($this->shuffled($perishable), 0, 15) as $n => $pid) {
            $left = max(0, $this->products[$pid]['stock']);
            $k = mt_rand(1, 3);
            for ($b = 0; $b < $k; $b++) {
                // first batch: 4 products expired, 4 expiring within 30 days, the rest later
                $days = $b === 0 ? ($n < 4 ? -mt_rand(3, 60) : ($n < 8 ? mt_rand(2, 29) : mt_rand(45, 540))) : mt_rand(60, 540);
                $exp = gmdate('Y-m-d', strtotime($today . ' UTC') + $days * 86400);
                $qty = $b === $k - 1 ? $left : (int) floor($left * $this->between(0.2, 0.6));
                if ($b === 0 && $n < 4) {
                    $qty = max($qty, mt_rand(2, 12)); // expired stock still on the shelf
                }
                $left = max(0, $left - $qty);
                $batches[] = ['product_id' => $pid, 'warehouse_id' => $this->chance(0.75) ? $wh['DEMO-DHK'] : $wh['DEMO-CTG'],
                    'lot_number' => 'DEMO-LOT-' . $pid . '-' . ($b + 1), 'quantity' => $qty,
                    'manufacture_date' => gmdate('Y-m-d', strtotime($exp . ' UTC') - mt_rand(300, 700) * 86400), 'expiry_date' => $exp,
                    'notes' => null, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now];
            }
        }
        $this->ins('batches', $batches);
    }

    // â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ money

    private function payments(): void
    {
        $pm = DB::table('payment_methods')->get(['id', 'slug', 'name'])->keyBy('slug');
        $names = ['cod' => 'Cash on Delivery', 'bkash' => 'bKash', 'nagad' => 'Nagad', 'rocket' => 'Rocket'];
        $rows = [];
        foreach ($this->orders as $o) {
            $m = $pm[$o['pm']] ?? null;
            $base = ['order_id' => $o['id'], 'payment_method_id' => $m->id ?? null, 'payment_method_slug' => $o['pm'],
                'payment_method_name' => $m->name ?? $names[$o['pm']], 'amount' => $o['total'], 'charge' => 0,
                'sender_number' => null, 'gateway_ref' => null, 'gateway_response' => null, 'verified_by' => null, 'verified_at' => null,
                'refunded_at' => null, 'admin_note' => null, 'ip_address' => null, 'user_agent' => null];
            if ($o['pm'] !== 'cod') {
                $at = $o['t'] + mt_rand(30, 600);
                $status = ['paid' => 'completed', 'pending' => 'pending_verification', 'failed' => 'failed', 'refunded' => 'refunded'][$o['ps']];
                $verified = $status === 'completed' || $status === 'refunded' ? min($this->now, $at + mt_rand(300, 6 * 3600)) : null;
                $rows[] = array_merge($base, [
                    'status' => $status, 'transaction_id' => strtoupper(substr($o['pm'], 0, 2)) . strtoupper($this->hex(8)),
                    'sender_number' => $this->identities[$o['idn']]['phone'],
                    'verified_by' => $verified ? $this->staffId() : null, 'verified_at' => $verified ? $this->ts($verified) : null,
                    'refunded_at' => $status === 'refunded' ? $this->ts($o['cancelled'] ?? $at) : null,
                    'created_at' => $this->ts($at), 'updated_at' => $this->ts($o['cancelled'] ?? $verified ?? $at),
                ]);
            } elseif ($o['delivered'] && in_array($o['status'], ['delivered', 'refunded'], true)) {
                $refunded = $o['status'] === 'refunded';
                $rows[] = array_merge($base, [
                    'status' => $refunded ? 'refunded' : 'completed', 'transaction_id' => 'COD-' . $o['number'],
                    'verified_at' => $this->ts($o['delivered']), 'refunded_at' => $refunded ? $this->ts($o['cancelled']) : null,
                    'created_at' => $this->ts($o['delivered']), 'updated_at' => $this->ts($refunded ? $o['cancelled'] : $o['delivered']),
                ]);
            }
        }
        $this->ins('payments', $rows);
    }

    private function expenses(): void
    {
        $cats = DB::table('expense_categories')->pluck('id', 'name');
        $cat = fn (string $n) => $cats[$n] ?? null;
        // online money per month, for the gateway fee line
        $online = [];
        $orders = [];
        foreach ($this->orders as $o) {
            $m = substr($this->localDate($o['t']), 0, 7);
            $orders[$m] = ($orders[$m] ?? 0) + 1;
            if ($o['pm'] !== 'cod' && $o['ps'] === 'paid') {
                $online[$m] = ($online[$m] ?? 0) + $o['total'];
            }
        }
        $avgOrders = max(1, array_sum($orders) / max(1, count($orders)));
        $rows = [];
        $seq = 0;
        $today = $this->localDate($this->now);
        $month = Carbon::createFromTimestamp($this->start + $this->off, 'UTC')->startOfMonth();
        $mi = 0;
        $add = function (?int $catId, string $title, float $amount, string $date, string $method) use (&$rows, &$seq, $today) {
            if (! $catId || $date > $today) {
                return;
            }
            $t = $this->at($date, $this->between(10, 18));
            $rows[] = ['expense_category_id' => $catId, 'title' => $title, 'amount' => round($amount, 2), 'expense_date' => $date,
                'payment_method' => $method, 'reference' => 'DEMO-EXP-' . str_pad((string) (++$seq), 4, '0', STR_PAD_LEFT), 'note' => null,
                'created_by' => $this->staffId(), 'created_at' => $this->ts($t), 'updated_at' => $this->ts($t)];
        };
        while ($month->format('Y-m') <= substr($today, 0, 7)) {
            $ym = $month->format('Y-m');
            $d = fn (int $day) => $ym . '-' . str_pad((string) min($day, $month->daysInMonth), 2, '0', STR_PAD_LEFT);
            $scale = ($orders[$ym] ?? $avgOrders) / $avgOrders;
            $add($cat('Rent'), 'Office & warehouse rent', $mi < 10 ? 35000 : 45000, $d(mt_rand(1, 5)), 'Bank transfer');
            $add($cat('Salary'), 'Staff salary ' . $month->format('M Y'), round(60000 * (1 + 0.6 * $mi / 18), -3), $d(mt_rand(28, 30)), 'Bank transfer');
            for ($k = 0, $n = mt_rand(3, 6); $k < $n; $k++) {
                $add($cat('Marketing / Ads'), $this->pickW(['Facebook ads' => 70, 'Google ads' => 15, 'Influencer promotion' => 10, 'Boosted post' => 5]),
                    round(mt_rand(4000, 22000) * $scale, -2), $d(mt_rand(1, 28)), $this->pick(['Card', 'Card', 'bKash']));
            }
            for ($k = 0; $k < 2; $k++) {
                $add($cat('Packaging'), $this->pick(['Poly mailer & boxes', 'Bubble wrap & tape', 'Printed packets']), round(mt_rand(3000, 8000) * $scale, -1), $d(mt_rand(1, 28)), 'Cash');
            }
            $add($cat('Courier / Delivery'), 'Courier return & pickup charges', mt_rand(1500, 4000), $d(mt_rand(10, 20)), 'bKash');
            $add($cat('Utilities'), 'Electricity & water bill', mt_rand(3500, 6500), $d(mt_rand(8, 15)), 'bKash');
            $add($cat('Internet / Software'), 'Internet, hosting & SMS', mt_rand(2500, 4800), $d(mt_rand(1, 10)), 'Card');
            for ($k = 0, $n = mt_rand(1, 2); $k < $n; $k++) {
                $add($cat('Transport'), 'Local transport & pickup', mt_rand(800, 3000), $d(mt_rand(1, 28)), 'Cash');
            }
            if ($this->chance(0.6)) {
                $add($cat('Office'), $this->pick(['Office supplies', 'Printer ink & paper', 'Tea & snacks']), mt_rand(1000, 5000), $d(mt_rand(1, 28)), 'Cash');
            }
            if ($this->chance(0.25)) {
                $add($cat('Maintenance'), $this->pick(['AC servicing', 'Computer repair', 'Shelf repair']), mt_rand(1500, 8000), $d(mt_rand(1, 28)), 'Cash');
            }
            if (! empty($online[$ym])) {
                $add($cat('Bank / Gateway Fees'), 'bKash / Nagad gateway fees', round($online[$ym] * 0.015, 2), $d(28), 'Bank transfer');
            }
            if ($this->chance(0.25)) {
                $add($cat('Other'), $this->pick(['Trade licence renewal', 'Photography for products', 'Miscellaneous']), mt_rand(1000, 9000), $d(mt_rand(1, 28)), 'Cash');
            }
            $month->addMonth();
            $mi++;
        }
        $this->ins('expenses', $rows);
    }

    private function customInvoices(): void
    {
        $biz = ['Rahman Trading Co.', 'Green Leaf Restaurant', 'Dhaka Corporate Gifts', 'Sunrise School', 'Bismillah Super Shop', 'Nova IT Solutions',
            'City Hospital Pharmacy', 'Al-Amin Enterprise', 'Shapla Boutique', 'Metro Office Supplies', 'Padma Event Management', 'Karnaphuli Traders'];
        $demo = array_values(array_filter($this->products, fn ($p) => $p['demo']));
        $rows = [];
        for ($i = 1; $i <= 40; $i++) {
            $t = $this->randomMoment($this->start + 30 * 86400);
            $issue = $this->localDate($t);
            $items = [];
            for ($k = 0, $n = mt_rand(1, 4); $k < $n; $k++) {
                $p = $this->pick($demo);
                $items[] = ['product_id' => $p['id'], 'name' => $p['name'], 'description' => null, 'qty' => mt_rand(5, 50),
                    'price' => round($p['price'] * $this->between(0.8, 0.95)), 'discount' => 0];
            }
            foreach ($items as &$it) {
                $it['total'] = round($it['qty'] * $it['price'], 2);
            }
            unset($it);
            $subtotal = round(array_sum(array_column($items, 'total')), 2);
            $dtype = $this->chance(0.5) ? 'percent' : 'fixed';
            $dval = $dtype === 'percent' ? $this->pick([0, 5, 10]) : $this->pick([0, 500, 1000]);
            $discount = $dtype === 'percent' ? round($subtotal * $dval / 100, 2) : min($subtotal, (float) $dval);
            $rate = $this->chance(0.4) ? 5 : 0;
            $tax = round(($subtotal - $discount) * $rate / 100, 2);
            $shipping = $this->pick([0, 0, 150, 300, 500]);
            $total = round($subtotal - $discount + $tax + $shipping, 2);
            $age = ($this->now - $t) / 86400;
            $status = $this->pickW($age > 60 ? ['paid' => 65, 'partial' => 15, 'unpaid' => 10, 'cancelled' => 7, 'draft' => 3] : ['paid' => 30, 'partial' => 25, 'unpaid' => 35, 'draft' => 10]);
            $paid = match ($status) {
                'paid' => $total,
                'partial' => round($total * $this->between(0.2, 0.8), 2),
                default => 0,
            };
            $cname = $this->pick($biz);
            $rows[] = ['number' => 'DEMO-CI-' . substr($issue, 0, 4) . '-' . str_pad((string) $i, 4, '0', STR_PAD_LEFT), 'type' => 'invoice', 'status' => $status,
                'user_id' => null, 'customer_name' => $cname, 'customer_phone' => $this->phone(), 'customer_email' => null, 'customer_address' => 'Dhaka',
                'issue_date' => $issue, 'due_date' => gmdate('Y-m-d', strtotime($issue . ' UTC') + $this->pick([7, 15, 30]) * 86400),
                'items' => json_encode($items, JSON_UNESCAPED_UNICODE), 'subtotal' => $subtotal, 'discount_type' => $dtype, 'discount_value' => $dval,
                'discount' => $discount, 'shipping' => $shipping, 'tax_rate' => $rate, 'tax' => $tax, 'total' => $total, 'paid_amount' => $paid,
                'payment_method' => $paid > 0 ? $this->pick(['Cash', 'bKash', 'Bank transfer', 'Cheque']) : null, 'notes' => null, 'terms' => null,
                'accent_color' => null, 'created_by' => $this->staffId(), 'created_at' => $this->ts($t), 'updated_at' => $this->ts($t)];
        }
        usort($rows, fn ($a, $b) => strcmp($a['created_at'], $b['created_at']));
        $this->ins('custom_invoices', $rows);
    }

    // â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ engagement

    private function reviewsWishlistsCarts(): void
    {
        $quality = [];
        foreach ($this->products as $pid => $p) {
            $quality[$pid] = $this->chance(0.1) ? -1.3 : $this->between(-0.3, 0.3);
        }
        $comments = [
            5 => ['Excellent product, highly recommended!', 'অসাধারণ প্রোডাক্ট, খুবই সন্তুষ্ট।', 'Very good quality and fast delivery.', 'দাম অনুযায়ী খুব ভালো।', 'Original product. Thank you!', 'প্যাকেজিং খুব সুন্দর ছিল।', null],
            4 => ['Good product, delivery took a bit long.', 'ভালো, তবে আরও ভালো হতে পারত।', 'Worth the price.', 'Nice, as described.', null],
            3 => ['Average quality.', 'মোটামুটি।', 'Okay for the price.', null],
            2 => ['Not as expected.', 'কোয়ালিটি ভালো না।', 'Size did not fit.', 'Color is different from the picture.'],
            1 => ['Very bad, product was damaged.', 'একদম বাজে, টাকা নষ্ট।', 'Looks like a fake product!'],
        ];
        $cands = [];
        foreach ($this->orders as $o) {
            if ($o['delivered'] && $o['status'] === 'delivered') {
                foreach ($o['items'] as $it) {
                    $cands[] = [$o, $it['product_id']];
                }
            }
        }
        $cands = $this->shuffled($cands);
        $seen = [];
        $rows = [];
        foreach ($cands as [$o, $pid]) {
            if (count($rows) >= 900) {
                break;
            }
            $uid = $o['user_id'];
            $key = ($uid ?: 'g' . $o['idn']) . '-' . $pid;
            if (isset($seen[$key]) || (! $uid && $this->chance(0.15))) {
                continue;
            }
            $t = $o['delivered'] + (int) ($this->between(0.5, 14) * 86400);
            if ($t > $this->now) {
                continue;
            }
            $seen[$key] = true;
            $base = $this->pickW([5 => 55, 4 => 25, 3 => 10, 2 => 5, 1 => 5]);
            $rating = (int) max(1, min(5, round($base + $quality[$pid] + 0.3 * $this->gauss())));
            $rows[] = ['user_id' => $uid, 'product_id' => $pid, 'order_id' => $o['id'], 'reviewer_name' => $uid ? null : $this->identities[$o['idn']]['name'],
                'rating' => $rating, 'comment' => $this->pick($comments[$rating]), 'is_approved' => $this->chance(0.85) ? 1 : 0,
                'created_at' => $this->ts($t), 'updated_at' => $this->ts($t)];
        }
        usort($rows, fn ($a, $b) => strcmp($a['created_at'], $b['created_at']));
        $this->ins('reviews', $rows);

        // wishlists
        $users = array_values(array_filter($this->identities, fn ($c) => $c['user_id']));
        $pw = array_map(fn ($p) => $p['w'] + 0.4, $this->products);
        $rows = [];
        $seen = [];
        $guard = 0;
        while (count($rows) < 600 && $guard++ < 5000) {
            $pid = $this->pickW($pw);
            if ($this->chance(0.15)) {
                $sid = 'demo-ws-' . $this->hex(16);
                $uid = null;
            } else {
                $u = $this->pick($users);
                $uid = $u['user_id'];
                $sid = null;
                if (isset($seen[$uid . '-' . $pid])) {
                    continue;
                }
                $seen[$uid . '-' . $pid] = true;
            }
            $t = $this->randomMoment(max($this->start, $this->products[$pid]['launch'], $uid ? $u['created'] : 0));
            $rows[] = ['user_id' => $uid, 'session_id' => $sid, 'product_id' => $pid, 'created_at' => $this->ts($t), 'updated_at' => $this->ts($t)];
        }
        $this->ins('wishlists', $rows);

        // carts left today (last 45 days)
        $rows = [];
        for ($i = 0; $i < 150; $i++) {
            $pid = $this->pickW($pw);
            $t = $this->randomMoment($this->now - 45 * 86400);
            $u = $this->chance(0.4) ? $this->pick($users) : null;
            $rows[] = ['user_id' => $u['user_id'] ?? null, 'session_id' => $u ? null : 'demo-cart-' . $this->hex(16), 'product_id' => $pid,
                'product_variant_combination_id' => null, 'quantity' => $this->pickW([1 => 80, 2 => 15, 3 => 5]), 'created_at' => $this->ts($t), 'updated_at' => $this->ts($t)];
        }
        $this->ins('carts', $rows);
    }

    private function traffic(): void
    {
        $sources = ['Facebook' => 45, 'Google' => 20, 'Direct / App' => 25, 'Instagram' => 5, 'YouTube' => 3, 'WhatsApp' => 1, 'Bing' => 1];
        $devices = ['Mobile' => 78, 'Desktop' => 17, 'Tablet' => 5];
        $landTypes = ['home' => 30, 'product' => 30, 'category' => 10, 'landing' => 10, 'shop' => 6, 'search' => 4, 'blog' => 6, 'other' => 4];
        $productSlugs = DB::table('products')->whereIn('id', array_keys($this->products))->pluck('slug', 'id');
        $lpList = array_values($this->landing);
        $staffIds = array_keys($this->staff);
        $rows = [];
        $lpViews = [];
        $url = function (string $type, ?array $lp = null) use ($productSlugs) {
            return match ($type) {
                'home' => '/', 'product' => '/products/' . $productSlugs[array_rand($productSlugs->all())], 'category' => '/shop/category/' . $this->pick(['fashion', 'beauty', 'electronics', 'grocery']),
                'landing' => '/' . ($lp['slug'] ?? 'demo-sundarban-honey'), 'shop' => '/shop', 'search' => '/shop?search=' . $this->pick(['panjabi', 'honey', 'watch']),
                'blog' => '/blog/' . $this->pick(['eid-fashion-guide', 'how-to-pick-honey', 'gadget-tips']), default => '/about',
            };
        };
        $session = function (int $t, bool $ordered, ?array $o = null) use (&$rows, &$lpViews, $sources, $devices, $landTypes, $url, $lpList, $staffIds) {
            $lp = null;
            if ($o && $o['lp']) {
                $type = 'landing';
                $lp = $o['lp'];
                $src = $this->pickW(['Facebook' => 80, 'Instagram' => 10, 'Direct / App' => 10]);
            } else {
                $src = $this->pickW($sources);
                $type = $this->pickW($src === 'Facebook' ? ['landing' => 25, 'product' => 45, 'home' => 20, 'category' => 10] : $landTypes);
                if ($type === 'landing') {
                    $avail = array_values(array_filter($lpList, fn ($l) => $l['from'] <= $t));
                    $lp = $avail ? $this->pick($avail) : null;
                    if (! $lp) {
                        $type = 'product';
                    }
                }
            }
            if ($lp) {
                $lpViews[$lp['slug']] = ($lpViews[$lp['slug']] ?? 0) + 1;
            }
            $team = ! $ordered && $this->chance(0.01);
            if ($ordered) {
                [$prod, $cart, $chk] = [1, 1, 1];
            } else {
                $prod = $type === 'product' || $type === 'landing' || $this->chance(0.45) ? 1 : 0;
                $cart = $prod && $this->chance(0.3) ? 1 : 0;
                $chk = $cart && $this->chance(0.45) ? 1 : 0;
            }
            $pages = $ordered ? mt_rand(3, 18) : ($prod ? mt_rand(2, 12) : ($this->chance(0.6) ? 1 : mt_rand(2, 4)));
            $dur = $pages * mt_rand(15, 80);
            $rows[] = [
                'visitor_key' => $o['visitor_key'] ?? 'demo-' . $this->hex(32), 'user_id' => $team ? $this->pick($staffIds) : ($o['user_id'] ?? null),
                'is_team' => $team ? 1 : 0, 'source' => $src, 'device' => $o['device'] ?? $this->pickW($devices), 'landing_type' => $type,
                'landing_url' => $url($type, $lp), 'pages' => $pages, 'reached_product' => $prod, 'reached_cart' => $cart, 'reached_checkout' => $chk,
                'ordered' => $ordered ? 1 : 0, 'cart_max' => $ordered ? $o['subtotal'] : ($cart ? mt_rand(3, 60) * 100 : 0),
                'started_at' => $this->ts($t), 'last_seen_at' => $this->ts(min($this->now, $t + $dur)),
            ];
        };
        foreach ($this->orders as $o) {
            if ($o['channel'] !== 'phone') {
                $session($o['t'] - mt_rand(60, 1500), true, $o);
            }
        }
        $sum = array_sum($this->dayW);
        $rest = 40000 - count($rows);
        foreach ($this->dayW as $d => $w) {
            $exp = $rest * $w / $sum;
            $n = (int) floor($exp) + ($this->chance($exp - floor($exp)) ? 1 : 0);
            for ($i = 0; $i < $n; $i++) {
                $t = $this->start + $d * 86400 + $this->hourOfDay();
                if ($t < $this->now) {
                    $session($t, false);
                }
            }
        }
        usort($rows, fn ($a, $b) => strcmp($a['started_at'], $b['started_at']));
        $this->ins('visitor_sessions', $rows);
        foreach ($lpViews as $slug => $n) {
            DB::table('landing_pages')->where('slug', $slug)->update(['views_count' => $n]);
        }

        // product views (some products are looked at a lot but rarely bought)
        $users = array_values(array_filter(array_column($this->identities, 'user_id')));
        $vw = [];
        foreach ($this->products as $pid => $p) {
            $vw[$pid] = ($p['w'] ** 0.7) * $this->between(0.6, 1.6) * ($pid % 9 === 0 ? 3 : 1);
        }
        $rows = [];
        $viewsOf = [];
        for ($i = 0; $i < 8000; $i++) {
            $pid = $this->pickW($vw);
            $t = $this->randomMoment(max($this->start, $this->products[$pid]['launch']));
            $n = $this->pickW([1 => 60, 2 => 22, 3 => 10, 4 => 5, 6 => 3]);
            $viewsOf[$pid] = ($viewsOf[$pid] ?? 0) + $n;
            $rows[] = ['user_id' => $this->chance(0.25) ? $this->pick($users) : null, 'session_id' => 'demo-pv-' . $this->hex(20),
                'product_id' => $pid, 'view_count' => $n, 'viewed_at' => $this->ts($t)];
        }
        usort($rows, fn ($a, $b) => strcmp($a['viewed_at'], $b['viewed_at']));
        $this->ins('product_views', $rows);
        foreach ($viewsOf as $pid => $n) {
            if ($this->products[$pid]['demo']) {
                DB::table('products')->where('id', $pid)->update(['views' => $n]);
            }
        }

        // searches
        $q = ['panjabi' => 30, 'পাঞ্জাবি' => 14, 'three piece' => 18, 'থ্রি পিস' => 10, 'saree' => 10, 'শাড়ি' => 8, 'hijab' => 10, 'lipstick' => 12,
            'লিপস্টিক' => 5, 'face wash' => 14, 'sunscreen' => 12, 'serum' => 8, 'power bank' => 16, 'earphone' => 14, 'smart watch' => 18, 'charger' => 12,
            'cable' => 8, 'rice cooker' => 8, 'blender' => 6, 'kettle' => 6, 'bedsheet' => 7, 'honey' => 16, 'মধু' => 12, 'ghee' => 10, 'ঘি' => 6,
            'mustard oil' => 6, 'সরিষার তেল' => 4, 'dates' => 8, 'খেজুর' => 6, 'diaper' => 12, 'baby lotion' => 5, 'cricket bat' => 4, 'football' => 4,
            'himu' => 4, 'হুমায়ূন আহমেদ' => 3, 'panjbi' => 4, 'smartwatch' => 6, 'earbuds' => 8, 'iphone 16 pro max' => 5, 'gaming laptop' => 4,
            'ps5' => 3, 'air fryer' => 5, 'perfume' => 6, 'আতর' => 3, 'jersey' => 4, 'sharee' => 2, 'lehenga' => 3];
        $rows = [];
        for ($i = 0; $i < 3000; $i++) {
            $t = $this->randomMoment($this->start);
            $rows[] = ['user_id' => $this->chance(0.2) ? $this->pick($users) : null, 'session_id' => 'demo-sq-' . $this->hex(20),
                'query' => (string) $this->pickW($q), 'searched_at' => $this->ts($t)];
        }
        usort($rows, fn ($a, $b) => strcmp($a['searched_at'], $b['searched_at']));
        $this->ins('search_queries', $rows);
    }

    private function checkoutLeads(): void
    {
        $rows = [];
        $web = array_values(array_filter($this->orders, fn ($o) => $o['channel'] !== 'phone'));
        $leadItems = fn (array $its) => json_encode(array_map(fn ($it) => ['product_id' => $it['product_id'], 'name' => $it['name'], 'qty' => $it['quantity'],
            'price' => $it['price'], 'variant' => $it['variant']], $its), JSON_UNESCAPED_UNICODE);
        $mk = function (int $t, array $c, array $items, float $subtotal, string $status, ?array $o) use (&$rows, $leadItems) {
            $contacted = in_array($status, ['contacted', 'recovered', 'dismissed'], true) && ! ($status === 'recovered' && $this->chance(0.4))
                ? min($this->now, $t + (int) ($this->between(0.5, 30) * 3600)) : null;
            if ($o && $contacted && $contacted > $o['t']) {
                $contacted = $t + (int) (($o['t'] - $t) * 0.5);
            }
            $rows[] = ['session_id' => 'demo-cl-' . $this->hex(24), 'user_id' => $c['user_id'], 'name' => $c['name'], 'phone' => $c['phone'],
                'address' => $c['address'], 'city' => $c['district'], 'zone' => $c['district'] === 'Dhaka' ? 'dhaka' : 'outside_dhaka',
                'items' => $leadItems($items), 'subtotal' => $subtotal, 'status' => $status, 'order_id' => $o['id'] ?? null,
                'contacted_at' => $contacted ? $this->ts($contacted) : null, 'sms_sent_at' => null, 'note' => null, 'ip_address' => null,
                'last_activity_at' => $this->ts($t + mt_rand(60, 900)), 'created_at' => $this->ts($t), 'updated_at' => $this->ts($o['t'] ?? $contacted ?? $t)];
        };
        foreach (array_slice($this->shuffled($web), 0, 120) as $o) {
            $t = $o['t'] - mt_rand(1200, 36 * 3600);
            $mk($t, $this->identities[$o['idn']] + ['user_id' => $o['user_id']], $o['items'], $o['subtotal'], 'recovered', $o);
        }
        $demo = array_keys(array_filter($this->products, fn ($p) => $p['demo']));
        $dw = ['Dhaka' => 40, 'Chattogram' => 10, 'Gazipur' => 6, 'Sylhet' => 4, 'Cumilla' => 3, 'Rajshahi' => 3, 'Khulna' => 3, 'Bogura' => 2];
        for ($i = 0; $i < 480; $i++) {
            $t = $this->randomMoment($this->start, $this->now - 1800);
            $age = ($this->now - $t) / 86400;
            $status = $age < 3 ? $this->pickW(['open' => 75, 'contacted' => 25]) : $this->pickW(['open' => 50, 'contacted' => 30, 'dismissed' => 20]);
            if ($this->chance(0.3) && $this->identities) {
                $c = $this->identities[mt_rand(0, count($this->identities) - 1)];
            } else {
                $c = $this->identities[$this->newIdentityTmp($dw)];
            }
            $items = [];
            for ($k = 0, $n = $this->pickW([1 => 70, 2 => 22, 3 => 8]); $k < $n; $k++) {
                $items[] = $this->item($this->pick($demo), $t, $this->pickW([1 => 80, 2 => 20]));
            }
            $mk($t, $c, $items, round(array_sum(array_column($items, 'subtotal')), 2), $status, null);
        }
        usort($rows, fn ($a, $b) => strcmp($a['created_at'], $b['created_at']));
        $this->ins('checkout_leads', $rows);
    }

    /** A one-off visitor (abandoned checkout) who is not part of the customer base. */
    private function newIdentityTmp(array $dw): int
    {
        $id = $this->newIdentity('lead', $this->now, $dw);
        $this->identities[$id]['churn'] = 0;

        return $id;
    }
}
