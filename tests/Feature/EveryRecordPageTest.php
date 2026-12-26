<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RouteObject;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Opens every page that shows one record (edit, view, print, analytics …) with a bare record of that
 * kind: only the columns the database insists on are filled. A shop starts with none of these, so a
 * page that breaks on its first vendor, banner or flash sale would otherwise be found by the owner.
 */
class EveryRecordPageTest extends TestCase
{
    use RefreshDatabase;

    /** Pages that rightly answer something other than 200 for a bare record. */
    private const ELSEWHERE = [
        // these go straight on to the record's own page
        'admin/categories/{category}' => [302],
        'admin/alerts/{alert}/open' => [404], // somebody else's alert
        'admin/products/{product}' => [302], 'admin/coupons/{coupon}' => [302],
        'orders/{order}/download/{item}' => [404], // not a digital product
    ];

    /** What a record must be before its page may be seen. */
    private const STATE = [
        'admin/bundles/{product}/manage' => [\App\Models\Product::class, ['type' => 'bundle']],
        'orders/{order}/return' => [\App\Models\Order::class, ['status' => 'delivered']],
        'blog/{blogPost}' => [\App\Models\BlogPost::class, ['status' => 'published', 'published_at' => '2026-01-01 00:00:00']],
        '{landingPage}' => [\App\Models\LandingPage::class, ['status' => 'published']],
    ];

    /** @var array<string, Model> */
    private array $made = [];

    public function test_admin_record_pages_open(): void
    {
        $this->open(fn (RouteObject $r) => str_starts_with($r->uri(), 'admin/'), 'admin');
    }

    public function test_shop_record_pages_open(): void
    {
        $this->open(fn (RouteObject $r) => ! str_starts_with($r->uri(), 'admin'), 'customer');
    }

    private function open(callable $wanted, string $role): void
    {
        Http::fake();
        Setting::set('two_factor_enabled', '0');
        $user = User::factory()->create(['role' => $role]);
        // staff look at somebody else's account; a shopper sees their own records
        $this->made[User::class] = $role === 'admin' ? User::factory()->create(['role' => 'customer']) : $user;
        $user->forceFill(['admin_last_active_at' => now()])->save();
        $broken = [];
        $opened = 0;
        $statuses = [];

        foreach (Route::getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true) || ! str_contains($route->uri(), '{') || ! $wanted($route)
                || ! str_starts_with(ltrim((string) $route->getActionName(), '\\'), 'App\\')) {
                continue;
            }
            if ($route->uri() === 'seller/products/{product}/edit') {
                continue; // see test_seller_panel_opens
            }
            if ($state = self::STATE[$route->uri()] ?? null) {
                $this->make($state[0])->forceFill($state[1])->saveQuietly();
            }
            if ($route->uri() === 'seller/products/{product}/edit') {
                continue; // needs an approved seller account: covered by the seller tests
            }
            if ($state = self::STATE[$route->uri()] ?? null) {
                $this->make($state[0])->forceFill($state[1])->saveQuietly();
            }
            try {
                $params = $this->parameters($route);
            } catch (\Throwable $e) {
                $broken[] = $route->uri() . ' — no record: ' . Str::limit($e->getMessage(), 200);
                continue;
            }
            if ($params === null) {
                continue;
            }

            $this->app['auth']->guard('web')->setUser($user->fresh());
            $level = ob_get_level();
            $response = $this->withSession(['2fa_passed' => $user->id])->get($route->uri() === '/' ? '/' : $this->path($route, $params));
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
            $opened++;
            $statuses[$response->getStatusCode()][] = $route->uri();
            if (! in_array($response->getStatusCode(), self::ELSEWHERE[$route->uri()] ?? [200], true)) {
                $broken[] = $route->uri() . ' — ' . $response->getStatusCode() . ' ' . Str::limit((string) $response->exception?->getMessage(), 260)
                    . ' @ ' . basename((string) $response->exception?->getFile()) . ':' . $response->exception?->getLine();
            }
        }

        if (getenv('PAGE_REPORT')) {
            foreach ($statuses as $code => $uris) {
                fwrite(STDOUT, "{$code} (" . count($uris) . ")" . ($code === 200 ? '' : ': ' . implode(', ', $uris)) . "\n");
            }
        }
        $this->assertGreaterThan(5, $opened);
        $this->assertSame([], $broken);
    }

    /** An approved seller with one product opens every page of the seller panel; somebody else's product stays shut. */
    public function test_seller_panel_opens(): void
    {
        $user = User::factory()->create(['role' => 'vendor']);
        $this->made[User::class] = $user;
        $vendor = $this->make(\App\Models\Vendor::class);
        $vendor->forceFill(['status' => 'approved', 'approved_at' => now()])->saveQuietly();
        $product = $this->make(\App\Models\Product::class);
        $product->forceFill(['seller_id' => $vendor->id])->saveQuietly();
        $opened = 0;
        foreach (Route::getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true) || ! str_starts_with($route->uri(), 'seller') || preg_match('/\{(?!product)/', $route->uri())) {
                continue;
            }
            $response = $this->actingAs($user->fresh())->get('/' . preg_replace('/\{product[^}]*\}/', $product->getRouteKey(), $route->uri()));
            $this->assertSame(200, $response->getStatusCode(), $route->uri() . ' — ' . ($response->baseResponse->exception ?? null)?->getMessage());
            $opened++;
        }
        $this->assertGreaterThan(3, $opened);

        $product->forceFill(['seller_id' => null])->saveQuietly();
        $this->actingAs($user->fresh())->get('/seller/products/' . $product->getRouteKey() . '/edit')->assertForbidden();
    }

    /** The shop with its first banner, flash sale, popup, blog post, home section and vendor all switched on. */
    public function test_shop_opens_with_one_of_everything(): void
    {
        Http::fake();
        $this->made[User::class] = User::factory()->create(['role' => 'customer']);
        foreach (\Illuminate\Support\Facades\File::allFiles(app_path('Models')) as $file) {
            $class = 'App\\Models\\' . str_replace(['/', '.php'], ['\\', ''], str_replace('\\', '/', $file->getRelativePathname()));
            if (! preg_match('/(Banner|HomeSection|FlashSale|FlashSaleProduct|PromoPopup|BlogPost|BlogCategory|Vendor|Page|Faq|Review|Category|Brand|Product|SeoCollection|LandingPage)$/', $class)) {
                continue;
            }
            $record = $this->make($class);
            $now = [];
            foreach (['status' => null, 'starts_at' => now()->subDay(), 'start_at' => now()->subDay(), 'ends_at' => now()->addDay(), 'end_at' => now()->addDay(), 'published_at' => now()->subDay()] as $name => $value) {
                if ($value && Schema::hasColumn($record->getTable(), $name)) {
                    $now[$name] = $value;
                }
            }
            if (Schema::hasColumn($record->getTable(), 'status') && preg_match("/'(published|approved|active)'/", (string) collect(Schema::getColumns($record->getTable()))->firstWhere('name', 'status')['type'], $m)) {
                $now['status'] = $m[1];
            }
            $record->forceFill($now)->saveQuietly();
        }
        \App\Support\StorefrontCache::bump();
        foreach (['/', '/shop', '/categories', '/flash-sale', '/blog', '/faq', '/cart', '/contact', '/sitemap.xml',
            '/products/' . $this->made[\App\Models\Product::class]->slug, '/shop/category/' . $this->made[\App\Models\Category::class]->slug] as $url) {
            $this->assertSame(200, ($r = $this->get($url))->getStatusCode(), $url . ' — ' . $r->exception?->getMessage());
        }
    }

    /** One record per model in the action's signature; null when a parameter is not a record (a token, a file name …). */
    private function parameters(RouteObject $route): ?array
    {
        $out = [];
        $types = collect($route->signatureParameters())->mapWithKeys(fn ($p) => [Str::snake($p->getName()) => $p->getType()]);
        foreach ($route->parameterNames() as $name) {
            $type = $types[Str::snake($name)] ?? null;
            $class = $type instanceof \ReflectionNamedType && ! $type->isBuiltin() ? $type->getName() : null;
            if (! $class || ! is_subclass_of($class, Model::class)) {
                return null;
            }
            $record = $this->make($class);
            $field = $route->bindingFieldFor($name);
            $out[$name] = $field ? $record->{$field} : $record->getRouteKey();
        }

        return $out;
    }

    private function path(RouteObject $route, array $params): string
    {
        return '/' . preg_replace_callback('/\{(\w+)[^}]*\}/', fn ($m) => rawurlencode((string) $params[$m[1]]), $route->uri());
    }

    private function make(string $class): Model
    {
        if (isset($this->made[$class])) {
            return $this->made[$class];
        }

        /** @var Model $model */
        $model = new $class;
        // some are made by the app itself together with the account (the CRM contact)
        if (Schema::hasColumn($model->getTable(), 'user_id') && $own = $class::withoutGlobalScopes()->where('user_id', $this->made[User::class]->id)->first()) {
            return $this->made[$class] = $own;
        }
        $values = [];
        $foreign = collect(Schema::getForeignKeys($model->getTable()))->keyBy(fn ($k) => $k['columns'][0]);
        foreach (Schema::getColumns($model->getTable()) as $column) {
            $name = $column['name'];
            if ($column['auto_increment'] || array_key_exists($name, $model->getAttributes())) {
                continue;
            }
            // a link to another record: fill it even when optional, unless it points at the same table
            if ($foreign->has($name)) {
                $table = $foreign[$name]['foreign_table'];
                if ($table !== $model->getTable() && ! $column['nullable'] && $parent = $this->modelFor($table)) {
                    $values[$name] = $this->make($parent)->getKey();
                }
                continue;
            }
            if ($column['nullable'] || $column['default'] !== null) {
                continue;
            }
            $values[$name] = $this->sample($name, $column);
        }
        foreach (['is_active' => 1, 'is_published' => 1, 'approval_status' => 'approved', 'user_id' => $this->made[User::class]->id ?? null] as $name => $value) {
            if ($value !== null && Schema::hasColumn($model->getTable(), $name)) {
                $values[$name] = $value;
            }
        }
        $id = \DB::table($model->getTable())->insertGetId($values + (Schema::hasColumn($model->getTable(), 'created_at') ? ['created_at' => now(), 'updated_at' => now()] : []));

        return $this->made[$class] = $class::withoutGlobalScopes()->findOrFail($id);
    }

    private function sample(string $name, array $column): mixed
    {
        $type = $column['type_name'];

        return match (true) {
            $type === 'enum' => trim(explode(',', Str::between($column['type'], '(', ')'))[0], "'"),
            in_array($type, ['int', 'bigint', 'smallint', 'mediumint', 'tinyint', 'decimal', 'double', 'float'], true) => 1,
            in_array($type, ['datetime', 'timestamp', 'date'], true) => now(),
            $type === 'time' => '10:00:00',
            $type === 'json', $type === 'longtext' && preg_match('/data|items|rules|settings|meta|payload|filters|conditions/', $name) === 1 => '[]',
            str_contains($name, 'email') => 'sample@example.test',
            str_contains($name, 'phone') => '01738264915',
            default => Str::limit('sample-' . str_replace('_', '-', $name), 18, ''),
        };
    }

    private function modelFor(string $table): ?string
    {
        static $map = null;
        if ($map === null) {
            $map = [];
            foreach (\Illuminate\Support\Facades\File::allFiles(app_path('Models')) as $file) {
                $class = 'App\\Models\\' . str_replace(['/', '.php'], ['\\', ''], str_replace('\\', '/', $file->getRelativePathname()));
                if (is_subclass_of($class, Model::class) && ! (new \ReflectionClass($class))->isAbstract()) {
                    $map[(new $class)->getTable()] ??= $class;
                }
            }
        }

        return $map[$table] ?? null;
    }
}
