<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'name', 'email', 'password', 'role', 'phone', 'avatar', 'is_active',
        'date_of_birth', 'gender', 'bio', 'referred_by',
        'google_id', 'facebook_id', 'linkedin_id', 'avatar_url',
    ];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'date_of_birth' => 'date',
            // Encrypted at rest — a raw DB dump alone can't be used to generate valid codes.
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'admin_last_active_at' => 'datetime',
        ];
    }

    /**
     * Rotate the remember-me token and drop every other active session for this user.
     * Called right after a password change — without this, a remember-me cookie or
     * session stolen before the change (XSS, shared device, leaked session-store row)
     * kept working after the user "fixed" their account by changing the password.
     */
    public function invalidateOtherSessions(?string $currentSessionId = null): void
    {
        $this->forceFill(['remember_token' => \Illuminate\Support\Str::random(60)])->save();

        DB::table('sessions')
            ->where('user_id', $this->id)
            ->when($currentSessionId, fn ($q) => $q->where('id', '!=', $currentSessionId))
            ->delete();
    }

    public function hasTwoFactorEnabled(): bool
    {
        // 2FA is email-OTP based (app/Models/Otp.php) rather than a persistent
        // authenticator-app secret, so confirmation timestamp alone is "enabled".
        return $this->two_factor_confirmed_at !== null;
    }

    // ── Role helpers ──────────────────────────────────────────────────────────

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isVendor(): bool
    {
        return $this->role === 'vendor';
    }

    public function canAccessVendorPanel(): bool
    {
        return $this->isVendor() && $this->vendor?->status === 'approved';
    }

    public function canAccessAdmin(): bool
    {
        // Fast path for built-in system roles
        if ($this->role === 'admin' || $this->role === 'manager' || $this->role === 'staff') {
            return true;
        }
        if ($this->role === 'customer') {
            return false;
        }

        // Custom roles: check the roles table
        return DB::table('roles')->where('name', $this->role)->where('can_access_admin', true)->where('is_active', true)->exists();
    }

    public function hasRole(string|array $role): bool
    {
        return is_array($role) ? in_array($this->role, $role) : $this->role === $role;
    }

    public static function roleLabel(string $role): string
    {
        // once per role per request: list pages (Activity Log, Users) print it on every row
        static $labels = [];

        return $labels[$role] ??= DB::table('roles')->where('name', $role)->value('display_name') ?? ucfirst($role);
    }

    public static function roleBadgeClass(string $role): string
    {
        // the colour chosen in the role editor; once per request (list pages print it on every row)
        static $badges = [];

        return $badges[$role] ??= (Role::where('name', $role)->first() ?? new Role(['name' => $role]))->badgeClass();
    }

    // ── Permission helpers ────────────────────────────────────────────────────

    /**
     * Roles, inherited roles, extra roles and per-user grants/denies all count — see
     * App\Support\Access\Access. Accepts "module.action", "prefix.*" and "a&b".
     */
    public function hasPermission(string $permission): bool
    {
        return \App\Support\Access\Access::can($this, $permission);
    }

    /** May this user open the given admin route (same rule the panel itself enforces)? */
    public function canRoute(string $routeName, array $parameters = []): bool
    {
        return \App\Support\Access\Access::canRoute($this, $routeName, $parameters);
    }

    public function effectivePermissions(): array
    {
        return array_keys(\App\Support\Access\Access::permissionSet($this));
    }

    /** Extra roles on top of users.role (each may expire). */
    public function extraRoles()
    {
        return $this->belongsToMany(Role::class, 'user_roles')->withPivot(['expires_at', 'assigned_by'])->withTimestamps();
    }

    // ── Relationships ─────────────────────────────────────────────────────────

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    public function cart()
    {
        return $this->hasMany(Cart::class);
    }

    public function addresses()
    {
        return $this->hasMany(Address::class);
    }

    public function wishlists()
    {
        return $this->hasMany(Wishlist::class);
    }

    public function reviews()
    {
        return $this->hasMany(Review::class);
    }

    public function returns()
    {
        return $this->hasMany(ProductReturn::class);
    }

    public function userPermissions()
    {
        return $this->hasMany(UserPermission::class);
    }

    public function supportTickets()
    {
        return $this->hasMany(SupportTicket::class);
    }

    public function loginActivities()
    {
        return $this->hasMany(LoginActivity::class)->latest('created_at');
    }

    public function notifications()
    {
        return $this->hasMany(UserNotification::class)->latest();
    }

    public function unreadNotificationsCount(): int
    {
        return $this->notifications()->where('is_read', false)->count();
    }

    public function referralCode()
    {
        return $this->hasOne(ReferralCode::class);
    }

    public function referrer()
    {
        return $this->belongsTo(User::class, 'referred_by');
    }

    public function pointTransactions()
    {
        return $this->hasMany(PointTransaction::class);
    }

    public function vendor()
    {
        return $this->hasOne(Vendor::class);
    }

    /** Their own photo, else the one from Google / Facebook sign-in, else null (App\Support\Avatar). */
    public function getPhotoUrlAttribute(): ?string
    {
        if ($this->attributes['avatar'] ?? null) {
            return Storage::disk('public')->url($this->attributes['avatar']);
        }
        $social = (string) ($this->attributes['avatar_url'] ?? '');

        return str_starts_with($social, 'https://') ? $social : null;
    }

    protected static function booted(): void
    {
        static::deleted(fn (User $user) => \App\Support\Avatar::forget($user->attributes['avatar'] ?? null));
    }
}
