<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateAdminAccountRequest;
use App\Http\Requests\Admin\UpdateSystemSettingsRequest;
use App\Models\AdminModel;
use App\Services\AdminAuditService;
use App\Services\AdminTwoFactorService;
use App\Services\SystemSettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class AdminSettingsController extends Controller
{
    public function index(Request $request, SystemSettingsService $settings, AdminTwoFactorService $twoFactor): View
    {
        $sections = [];
        foreach (array_diff(SystemSettingsService::SECTIONS, ['lucky', 'marketing']) as $section) {
            $sections[$section] = ['values' => $settings->section($section), 'revision' => $settings->revision($section)];
        }

        return view('admin.settings.index', [
            'sections' => $sections,
            'goTyme' => $settings->goTymeDetails(),
            'account' => $request->user('admin'),
            'security' => $twoFactor->setupViewData($request->user('admin'), $request->session()),
            'admins' => AdminModel::orderBy('name')->get(['id', 'name', 'email']),
        ]);
    }

    public function update(UpdateSystemSettingsRequest $request, string $section, SystemSettingsService $settings): RedirectResponse
    {
        $values = $request->validated('values');
        $previousQrPath = null;
        $uploadedQrPath = null;

        if ($section === 'gotyme') {
            $previousQrPath = $settings->section('gotyme')['qr_image_path'];
            if ($request->hasFile('qr_image_file')) {
                $uploadedQrPath = $request->file('qr_image_file')->store('payment-qr', 'public');
                $values['qr_image_path'] = $uploadedQrPath;
            } elseif ($request->boolean('remove_qr_image')) {
                $values['qr_image_path'] = '';
            }
        }

        try {
            $settings->save($section, $values, (int) $request->validated('revision'), $request->user('admin'));
        } catch (\Throwable $exception) {
            // Do not leave an orphaned upload when the save is rejected (e.g. a stale revision).
            if ($uploadedQrPath) {
                Storage::disk('public')->delete($uploadedQrPath);
            }

            throw $exception;
        }

        if ($section === 'gotyme' && $previousQrPath && ($values['qr_image_path'] ?? $previousQrPath) !== $previousQrPath) {
            Storage::disk('public')->delete($previousQrPath);
        }

        if ($section === 'lucky') {
            return redirect()->route('admin.promotions.index')->with('success', 'Daily Lucky attempts saved.');
        }
        if ($section === 'marketing') {
            return redirect()->route('admin.email-campaigns.index')->with('success', 'Email sending limits saved.');
        }

        return redirect()->to(route('admin.settings.index').'#'.$section)
            ->with('success', ($section === 'gotyme' ? 'GoTyme payment' : ucfirst($section)).' settings saved.');
    }

    /**
     * Update the signed-in admin's own name, login email, and (optionally) password.
     */
    public function updateAccount(UpdateAdminAccountRequest $request): RedirectResponse
    {
        /** @var AdminModel $admin */
        $admin = $request->user('admin');
        $before = $admin->only(['name', 'email']);
        $validated = $request->validated();
        $passwordChanged = filled($validated['password'] ?? null);

        $admin->fill(['name' => $validated['name'], 'email' => $validated['email']]);
        if ($passwordChanged) {
            $admin->password = $validated['password'];
        }
        $admin->save();

        AdminAuditService::recordAction($admin, 'account_updated', $before, [
            ...$admin->only(['name', 'email']),
            'password_changed' => $passwordChanged,
        ], $admin);

        if ($passwordChanged) {
            $request->session()->regenerate();
        }

        return redirect()->to(route('admin.settings.index').'#account')
            ->with('success', $passwordChanged ? 'Account details and password updated.' : 'Account details updated.');
    }
}
