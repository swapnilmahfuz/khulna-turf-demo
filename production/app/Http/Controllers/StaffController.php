<?php

namespace App\Http\Controllers;

use App\Services\Ops\StaffService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StaffController extends Controller
{
    public function index(StaffService $staff): View
    {
        return view('admin.staff', ['people' => $staff->all(), 'grantable' => StaffService::GRANTABLE]);
    }

    public function store(Request $request, StaffService $staff): RedirectResponse
    {
        $d = $request->validate(['name' => ['required', 'string', 'max:100'], 'login' => ['required', 'string', 'max:100'], 'role' => ['required', 'string', 'max:20'], 'password' => ['required', 'string', 'max:100']]);
        $staff->create($request->user(), $d['name'], $d['login'], $d['role'], $d['password']);

        return back()->with('status', 'The person was added.');
    }

    public function update(Request $request, StaffService $staff, int $id): RedirectResponse
    {
        $d = $request->validate(['name' => ['required', 'string', 'max:100'], 'role' => ['required', 'string', 'max:20']]);
        $staff->update($request->user(), $id, $d['name'], $d['role']);
        foreach (StaffService::GRANTABLE as $key) {
            $staff->setPermission($request->user(), $id, $key, $request->boolean('perm_'.str_replace('.', '_', $key)));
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
