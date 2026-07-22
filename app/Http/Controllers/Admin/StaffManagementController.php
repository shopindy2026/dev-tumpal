<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\StoreUser;
use App\Services\MerchantStaffManagementService;
use App\Support\AdminStoreResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StaffManagementController extends Controller
{
    public function store(
        Request $request,
        AdminStoreResolver $adminStoreResolver,
        MerchantStaffManagementService $merchantStaffManagementService,
    ): RedirectResponse {
        $store = $adminStoreResolver->resolve($request->user());

        if ($store === null) {
            return redirect()->route('admin.create-store');
        }

        $validated = $this->validatePayload($request);

        try {
            $merchantStaffManagementService->addMember(
                $store,
                (string) $validated['email'],
                (string) $validated['role'],
                (array) ($validated['permissions'] ?? []),
            );

            return redirect('/admin/settings/staff')
                ->with('status', 'Team member added.');
        } catch (ValidationException $exception) {
            return back()->withInput()->withErrors($exception->errors());
        }
    }

    public function update(
        Request $request,
        StoreUser $member,
        AdminStoreResolver $adminStoreResolver,
        MerchantStaffManagementService $merchantStaffManagementService,
    ): RedirectResponse {
        $store = $adminStoreResolver->resolve($request->user());

        if ($store === null) {
            return redirect()->route('admin.create-store');
        }

        $validated = $this->validatePayload($request, false);

        try {
            $merchantStaffManagementService->updateMember(
                $store,
                $member,
                (string) $validated['role'],
                (array) ($validated['permissions'] ?? []),
            );

            return redirect('/admin/settings/staff/'.$member->id.'/edit')
                ->with('status', 'Team access updated.');
        } catch (ValidationException $exception) {
            return back()->withInput()->withErrors($exception->errors());
        }
    }

    public function destroy(
        Request $request,
        StoreUser $member,
        AdminStoreResolver $adminStoreResolver,
        MerchantStaffManagementService $merchantStaffManagementService,
    ): RedirectResponse {
        $store = $adminStoreResolver->resolve($request->user());

        if ($store === null) {
            return redirect()->route('admin.create-store');
        }

        try {
            $merchantStaffManagementService->removeMember($store, $member);

            return redirect('/admin/settings/staff')
                ->with('status', 'Team member removed from this store.');
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors());
        }
    }

    /**
     * @return array{email?: string, role: string, permissions?: array<int, string>}
     */
    private function validatePayload(Request $request, bool $requireEmail = true): array
    {
        return $request->validate([
            'email' => array_filter([
                $requireEmail ? 'required' : 'nullable',
                'email',
                'max:255',
            ]),
            'role' => ['required', Rule::in([StoreUser::ROLE_ADMIN, StoreUser::ROLE_STAFF])],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string'],
        ]);
    }
}
