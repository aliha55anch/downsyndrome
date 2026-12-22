<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\DoctorProfile;
use App\Support\SafeMail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Support\Facades\DB;

class UserManagementController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search'));
        $role = (string) $request->query('role', '');
        $allowedFilters = ['parent', 'staff', 'doctors', 'pending_doctor', 'under_review', 'approved_doctor', 'rejected', 'suspended', 'admin'];
        if (! in_array($role, $allowedFilters, true)) {
            $role = '';
        }

        $users = User::query()
            ->when($role === 'doctors', fn ($query) => $query->whereHas('doctorProfile'))
            ->when($role === 'pending_doctor', fn ($query) => $query->whereHas('doctorProfile', fn ($profiles) => $profiles->where('status', DoctorProfile::STATUS_PENDING)))
            ->when($role === 'under_review', fn ($query) => $query->whereHas('doctorProfile', fn ($profiles) => $profiles->where('status', DoctorProfile::STATUS_UNDER_REVIEW)))
            ->when($role === 'approved_doctor', fn ($query) => $query->whereHas('doctorProfile', fn ($profiles) => $profiles->where('status', DoctorProfile::STATUS_APPROVED)))
            ->when($role === 'rejected', fn ($query) => $query->whereHas('doctorProfile', fn ($profiles) => $profiles->where('status', DoctorProfile::STATUS_REJECTED)))
            ->when($role === 'suspended', fn ($query) => $query->whereHas('doctorProfile', fn ($profiles) => $profiles->where('status', DoctorProfile::STATUS_SUSPENDED)))
            ->when(in_array($role, ['parent', 'staff', 'admin'], true), fn ($query) => $query->where('role', $role))
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($searchQuery) use ($search): void {
                    $searchQuery
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->with('doctorProfile')
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.users.index', [
            'users' => $users,
            'search' => $search,
            'role' => $role,
            'roles' => [User::ROLE_PARENT, User::ROLE_STAFF, User::ROLE_ADMIN],
        ]);
    }

    public function updateRole(Request $request, User $user): RedirectResponse
    {
        abort_if($user->closed_at !== null, 409, 'This account has been deleted.');
        $validated = $request->validate([
            'role' => ['required', 'in:parent,staff,admin'],
        ]);

        if ($user->doctorProfile()->exists() || $user->hasRole(User::ROLE_PENDING_DOCTOR, User::ROLE_APPROVED_DOCTOR)) {
            return back()->withErrors(['role' => 'Use Doctor Management to review a doctor application. General role editing cannot verify doctors.']);
        }

        if ($user->is(auth()->user())) {
            return back()->withErrors(['role' => 'You cannot change your own role.']);
        }

        if ($user->isAdmin() && $validated['role'] !== User::ROLE_ADMIN && User::where('role', User::ROLE_ADMIN)->count() <= 1) {
            return back()->withErrors(['role' => 'The last administrator cannot be changed to another role.']);
        }

        $user->forceFill(['role' => $validated['role']])->save();
        if ($validated['role'] !== User::ROLE_STAFF) {
            $user->permissions()->delete();
        }

        return back()->with('status', "The role for {$user->name} was updated.");
    }

    /**
     * Access management: an administrator explicitly grants admin portal areas to a staff account.
     * The route is administrator-only, and the grantable list never includes user or access management,
     * so staff can never grant or change permissions themselves.
     */
    public function updatePermissions(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', 'distinct', 'in:'.implode(',', array_keys(User::PERMISSIONS))],
        ]);

        if ($user->is($request->user()) || $user->isAdmin()) {
            return back()->withErrors(['permissions' => 'Administrators already have full access; permissions apply to staff accounts only.']);
        }
        if ($user->doctorProfile()->exists() || $user->hasRole(User::ROLE_PENDING_DOCTOR, User::ROLE_APPROVED_DOCTOR)) {
            return back()->withErrors(['permissions' => 'Doctor accounts cannot receive administration access.']);
        }
        if (! $user->isStaff()) {
            return back()->withErrors(['permissions' => 'Change the role of this account to Staff before granting portal access.']);
        }

        $granted = collect($data['permissions'] ?? [])->unique()->values();
        DB::transaction(function () use ($user, $granted, $request): void {
            $user->permissions()->whereNotIn('permission', $granted->all())->delete();
            foreach ($granted as $permission) {
                $user->permissions()->firstOrCreate(['permission' => $permission], ['granted_by' => $request->user()->id]);
            }
        });

        return back()->with('status', $granted->isEmpty()
            ? "All portal access was removed from {$user->name}."
            : "Portal access for {$user->name} was updated.");
    }

    public function storeAdmin(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', 'string', 'min:8'],
        ]);

        $admin = User::create([
            'first_name' => $validated['first_name'],
            'last_name' => $validated['last_name'],
            'name' => $validated['first_name'].' '.$validated['last_name'],
            'email' => $validated['email'],
            'password' => $validated['password'],
        ]);
        $admin->forceFill(['role' => User::ROLE_ADMIN])->save();
        $sent = SafeMail::send(fn () => $admin->sendEmailVerificationNotification());

        return redirect()->route('admin.users.show', $admin)->with('status', $sent
            ? 'Administrator account created. A verification email was sent to '.$admin->email.'. They can sign in after opening the link in it.'
            : 'Administrator account created, but the verification email could not be sent. They can request a new link from the sign-in page.');
    }

    public function updateAdminPassword(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->isAdmin(), 404);

        $validated = $request->validate([
            'password' => ['required', 'confirmed', 'string', 'min:8'],
        ]);

        $user->forceFill(['password' => $validated['password']])->save();

        return back()->with('status', "The administrator password for {$user->name} was updated.");
    }

    public function show(User $user): View|RedirectResponse
    {
        if ($user->doctorProfile()->exists()) {
            return redirect()->route('admin.doctors.show', $user->doctorProfile()->firstOrFail());
        }

        return view('admin.users.show', [
            'user' => $user->load(['parentProfile', 'children', 'permissions']),
            'availablePermissions' => User::PERMISSIONS,
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'], 'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email,'.$user->id], 'role' => ['required', 'in:parent,staff,admin'],
            'date_of_birth' => ['nullable', 'date', 'before_or_equal:today'], 'contact' => ['nullable', 'string', 'max:50'],
        ]);
        if ($user->doctorProfile()->exists() || $user->hasRole(User::ROLE_PENDING_DOCTOR, User::ROLE_APPROVED_DOCTOR)) {
            return back()->withErrors(['role' => 'Use Doctor Management to review a doctor application.']);
        }
        if ($user->is($request->user()) && $data['role'] !== User::ROLE_ADMIN) return back()->withErrors(['role' => 'You cannot remove your own administrator access.']);
        // A new address has to be verified by its owner before the account can be used again. An administrator
        // editing their own address stays verified, so a typo cannot lock them out of the portal.
        $emailChanged = strtolower($data['email']) !== strtolower($user->email) && ! $user->is($request->user());
        $user->forceFill([
            'first_name' => $data['first_name'], 'last_name' => $data['last_name'],
            'name' => $data['first_name'].' '.$data['last_name'], 'email' => $data['email'], 'role' => $data['role'],
        ] + ($emailChanged ? ['email_verified_at' => null] : []))->save();
        if ($emailChanged) {
            SafeMail::send(fn () => $user->sendEmailVerificationNotification());
        }
        if ($data['role'] !== User::ROLE_STAFF) {
            $user->permissions()->delete();
        }
        $user->parentProfile()->updateOrCreate([], ['date_of_birth' => $data['date_of_birth'] ?? null, 'contact' => $data['contact'] ?? null]);
        return back()->with('status', $emailChanged
            ? 'User information updated. A verification link was sent to the new email address; they can sign in after opening it.'
            : 'User information updated.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($user->is($request->user())) return back()->withErrors(['user' => 'You cannot delete your own account here.']);
        if ($user->isAdmin() && User::where('role', User::ROLE_ADMIN)->count() <= 1) return back()->withErrors(['user' => 'The last administrator cannot be deleted.']);
        if ($user->doctorProfile()->exists()) return back()->withErrors(['user' => 'Doctor verification history is retained. Suspend the doctor through Doctor Management instead.']);
        if ($user->patientAppointments()->exists() || $user->sentAppointmentPayments()->exists()) return back()->withErrors(['user' => 'Appointment and payment history is retained; this account cannot be deleted.']);
        if ($user->doctorVerificationEvents()->exists() || $user->reviewedDoctorProfiles()->exists() || $user->reviewedDoctorDocuments()->exists()) {
            return back()->withErrors(['user' => 'This account is part of the doctor verification audit history and cannot be deleted.']);
        }
        $user->delete();
        return redirect()->route('admin.users.index')->with('status', 'User deleted.');
    }
}
