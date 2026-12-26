<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use App\Support\Access\Access;
use App\Support\Avatar;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $query = User::query();

        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $q->where('name', 'like', '%' . $request->search . '%')
                  ->orWhere('email', 'like', '%' . $request->search . '%');
            });
        }

        if ($request->filled('role')) {
            $query->where('role', $request->role);
        }

        // Never show the currently logged-in admin in the list
        $query->where('id', '!=', auth()->id());

        $users = $query->withCount('orders')->latest()->paginate(15)->withQueryString();
        $roles = Role::orderBy('display_name')->get();
        return view('admin.users.index', compact('users', 'roles'));
    }

    public function create()
    {
        $roles = Role::orderBy('is_system', 'desc')->orderBy('display_name')->get();
        return view('admin.users.create', compact('roles'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'name'     => 'required|string|max:255',
            'email'    => 'required|email|unique:users,email',
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'role'     => 'required|exists:roles,name',
            'phone'    => 'nullable|string|max:20',
        ]);
        if (! $this->managesAccess() && $request->role !== 'customer') {
            return back()->withInput()->with('error', 'Only an admin (or someone who may manage access) can create staff accounts.');
        }

        if ($e = $this->beyondMe($request->role)) {
            return $e;
        }

        $user = User::create([
            'name'      => $request->name,
            'email'     => $request->email,
            'password'  => Hash::make($request->password),
            'role'      => $request->role,
            'phone'     => $request->phone,
            'is_active' => $request->boolean('is_active', true),
        ]);

        if ($user->role !== 'customer') {
            Access::audit('user.role', 'user', $user->id, ['fields' => ['role' => [null, User::roleLabel($user->role)]]], $user->name);
        }

        return redirect()->route('admin.users.index')->with('success', 'User created successfully.');
    }

    public function show(User $user)
    {
        $user->load('orders');
        $pointTransactions = $user->pointTransactions()->with('order')->latest()->paginate(15);
        return view('admin.users.show', compact('user', 'pointTransactions'));
    }

    public function edit(User $user)
    {
        if ($guard = $this->guardTarget($user)) {
            return $guard;
        }
        if ($user->id === auth()->id()) {
            return redirect()->route('profile.edit')->with('error', 'Manage your own account from your profile page.');
        }

        $roles = Role::orderBy('is_system', 'desc')->orderBy('display_name')->get();
        $access = $user->isAdmin() ? null : Access::compute($user);

        return view('admin.users.edit', compact('user', 'roles', 'access'));
    }

    public function update(Request $request, User $user)
    {
        // This tool manages OTHER users only — self-management (including role/permissions)
        // happens via /profile, so this account can never grant itself extra access here.
        if ($user->id === auth()->id()) {
            return redirect()->route('profile.edit')->with('error', 'Manage your own account from your profile page.');
        }

        $guard = $this->guardTarget($user);
        if ($guard) {
            return $guard;
        }

        $request->validate([
            'name'      => 'required|string|max:255',
            'email'     => 'required|email|unique:users,email,' . $user->id,
            'role'      => 'required|exists:roles,name',
            'phone'     => 'nullable|string|max:20',
            'is_active' => 'boolean',
            'password'  => ['nullable', 'confirmed', Rules\Password::defaults()],
        ]);

        // Without "Manage a user's roles & permissions" the role, permissions and a staff account's sign-in details stay as
        // they are — a manager could otherwise make themselves (or a friend) an admin, or take over
        // the admin's account by changing its email/password.
        if (! $this->managesAccess()) {
            if ($request->role !== $user->role) {
                return back()->withInput()->with('error', 'Only an admin (or someone who may manage access) can change roles or permissions.');
            }
            if ($user->canAccessAdmin() && ($request->email !== $user->email || $request->filled('password'))) {
                return back()->withInput()->with('error', "Only an admin can change a staff account's email or password.");
            }
        }

        // Someone who manages access still cannot hand out a role above their own, nor take over the
        // account of a colleague who can do more than they can.
        if ($request->role !== $user->role && ($e = $this->beyondMe($request->role))) {
            return $e;
        }
        if (($request->role !== $user->role || $request->email !== $user->email || $request->filled('password'))
            && Access::beyond(auth()->user(), $user->effectivePermissions())) {
            return back()->withInput()->with('error', 'This user has permissions you do not have, so only an admin can change their role, email or password.');
        }

        // Prevent removing the last admin
        if ($user->isAdmin() && $request->role !== 'admin') {
            $adminCount = User::where('role', 'admin')->count();
            if ($adminCount <= 1) {
                return back()->with('error', 'Cannot change the role of the last admin.');
            }
        }

        $data = [
            'name'      => $request->name,
            'email'     => $request->email,
            'role'      => $request->role,
            'phone'     => $request->phone,
            'is_active' => $request->boolean('is_active'),
        ];

        if ($request->filled('password')) {
            $data['password'] = Hash::make($request->password);
        }

        $oldRole = $user->role;
        $user->update($data);
        if ($oldRole !== $user->role) {
            Access::audit('user.role', 'user', $user->id, ['fields' => ['role' => [User::roleLabel($oldRole), User::roleLabel($user->role)]]], $user->name);
            Access::flush();
        }

        return redirect()->route('admin.users.index')->with('success', 'User updated successfully.');
    }

    /** A photo for (or taken off) somebody else's account, from their page. */
    public function photo(Request $request, User $user)
    {
        abort_if($this->guardTarget($user), 403, 'Only an admin can change an admin account.');
        $request->validate(['photo' => Avatar::RULES], ['photo.*' => 'Please choose a JPG or PNG photo of up to 8 MB.']);
        Avatar::save($user, $request->file('photo'));

        return response()->json(['message' => 'Photo saved.', 'url' => $user->photo_url]);
    }

    public function removePhoto(User $user)
    {
        abort_if($this->guardTarget($user), 403, 'Only an admin can change an admin account.');
        Avatar::remove($user);

        return response()->json(['message' => 'Photo removed.', 'url' => null]);
    }

    public function destroy(User $user)
    {
        if ($guard = $this->guardTarget($user)) {
            return $guard;
        }
        if ($user->id === auth()->id()) {
            return back()->with('error', 'You cannot delete your own account.');
        }
        if ($user->isAdmin() && User::where('role', 'admin')->count() <= 1) {
            return back()->with('error', 'Cannot delete the last admin.');
        }
        if (Access::beyond(auth()->user(), $user->effectivePermissions())) {
            return back()->with('error', 'This user has permissions you do not have, so only an admin can delete the account.');
        }
        $user->delete();
        return redirect()->route('admin.users.index')->with('success', 'User deleted.');
    }

    /** An error response when $roleName gives more than the person assigning it has. */
    private function beyondMe(string $roleName)
    {
        $me = auth()->user();
        $role = Role::where('name', $roleName)->first();
        if ($me->isAdmin() || $roleName === 'customer' || ! $role) {
            return null;
        }
        if ($roleName === 'admin' || Access::beyond($me, Access::rolePermissionNames($role->id))) {
            return back()->withInput()->with('error', "Only an admin can give the role \"{$role->display_name}\": it has permissions you do not have.");
        }

        return null;
    }

    /** Admin, or someone with "Users › Manage a user's roles & permissions": may hand out roles. */
    private function managesAccess(): bool
    {
        $me = auth()->user();

        return $me->isAdmin() || $me->hasPermission('users.access');
    }

    /** Only an admin may edit or delete an admin account. */
    private function guardTarget(User $user)
    {
        if ($user->isAdmin() && ! auth()->user()->isAdmin()) {
            return redirect()->route('admin.users.index')->with('error', 'Only an admin can change an admin account.');
        }

        return null;
    }
}
