<?php

namespace App\Http\Controllers;

use App\Services\Ops\StaffService;
use App\Support\Capabilities;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StaffController extends Controller
{
    /** @return array<int,string> the keys ticked on a form (names perm_booking_create ...) */
    private function ticked(Request $request): array
    {
        return array_values(array_filter(StaffService::tickable(), fn (string $k) => $request->boolean('perm_'.str_replace('.', '_', $k))));
    }

    public function index(StaffService $staff): View
    {
        $groups = [];
        foreach (StaffService::tickable() as $key) {
            $groups[Capabilities::groupOf($key)][$key] = Capabilities::ALL[$key][0];
        }
        $defaults = [];
        foreach (StaffService::ROLES as $role) {
            $defaults[$role] = array_values(array_filter(StaffService::tickable(), fn (string $k) => Capabilities::roleHasByDefault($role, $k)));
        }

        return view('admin.staff', ['people' => $staff->all(), 'groups' => $groups, 'defaults' => $defaults]);
    }

    public function store(Request $request, StaffService $staff): RedirectResponse
    {
        $d = $request->validate(['name' => ['required', 'string', 'max:100'], 'login' => ['required', 'string', 'max:100'], 'role' => ['required', 'string', 'max:20'], 'password' => ['required', 'string', 'max:100']]);
        $staff->create($request->user(), $d['name'], $d['login'], $d['role'], $d['password'], $request->has('ticks_sent') ? $this->ticked($request) : null);

        return back()->with('status', 'The person was added.');
    }

    public function update(Request $request, StaffService $staff, int $id): RedirectResponse
    {
        $d = $request->validate(['name' => ['required', 'string', 'max:100'], 'role' => ['required', 'string', 'max:20']]);
        $staff->update($request->user(), $id, $d['name'], $d['role']);
        if ($request->has('ticks_sent')) {
            $staff->applyTicks($request->user(), $id, $this->ticked($request));
        } else {
            // an older form (only the three extra permissions)
            foreach (StaffService::GRANTABLE as $key) {
                $staff->setPermission($request->user(), $id, $key, $request->boolean('perm_'.str_replace('.', '_', $key)));
            }
        }

        return back()->with('status', 'Saved.');
    }

    public function active(Request $request, StaffService $staff, int $id): RedirectResponse
    {
        $staff->setActive($request->user(), $id, $request->boolean('active'));

        return back()->with('status', 'Saved.');
    }

    public function password(Request $request, StaffService $staff, int $id): RedirectResponse
    {
        $staff->resetPassword($request->user(), $id, (string) $request->validate(['password' => ['required', 'string', 'max:100']])['password']);

        return back()->with('status', 'The password was changed. The person must log in again.');
    }
}
