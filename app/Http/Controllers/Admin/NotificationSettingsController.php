<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Services\EnsureStoreNotificationDefaultsService;
use App\Services\ManageNotificationTemplatesService;
use App\Support\AdminStoreResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class NotificationSettingsController extends Controller
{
    public function update(
        Request $request,
        AdminStoreResolver $adminStoreResolver,
        EnsureStoreNotificationDefaultsService $ensureStoreNotificationDefaultsService,
    ): RedirectResponse {
        $store = $this->resolveStore($request, $adminStoreResolver);
        $settings = $ensureStoreNotificationDefaultsService->ensureForStore($store);
        $validated = $request->validate([
            'customer_whatsapp_enabled' => ['nullable', 'boolean'],
            'customer_email_enabled' => ['nullable', 'boolean'],
            'merchant_whatsapp_enabled' => ['nullable', 'boolean'],
            'merchant_email_enabled' => ['nullable', 'boolean'],
            'default_language' => ['required', 'in:id,en'],
            'sender_display_name' => ['nullable', 'string', 'max:120', 'not_regex:/[\x00-\x1F\x7F<>"]/u'],
            'reply_to_email' => ['nullable', 'email', 'max:255'],
        ]);

        $settings->forceFill([
            'customer_whatsapp_enabled' => (bool) ($validated['customer_whatsapp_enabled'] ?? false),
            'customer_email_enabled' => (bool) ($validated['customer_email_enabled'] ?? false),
            'merchant_whatsapp_enabled' => (bool) ($validated['merchant_whatsapp_enabled'] ?? false),
            'merchant_email_enabled' => (bool) ($validated['merchant_email_enabled'] ?? false),
            'default_language' => (string) $validated['default_language'],
            'sender_display_name' => filled($validated['sender_display_name'] ?? null)
                ? trim((string) $validated['sender_display_name'])
                : null,
            'reply_to_email' => filled($validated['reply_to_email'] ?? null)
                ? strtolower(trim((string) $validated['reply_to_email']))
                : null,
        ])->save();

        return redirect('/admin/settings/notifications')->with('status', 'Notification settings updated.');
    }

    public function saveTemplate(
        string $template,
        Request $request,
        AdminStoreResolver $adminStoreResolver,
        ManageNotificationTemplatesService $manageNotificationTemplatesService,
    ): RedirectResponse {
        $store = $this->resolveStore($request, $adminStoreResolver);
        $validated = $request->validate([
            'intent' => ['required', 'in:draft,apply'],
            'subject' => ['nullable', 'string', 'max:180'],
            'body' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        if ($validated['intent'] === 'draft') {
            $manageNotificationTemplatesService->saveDraft($store, $template, $validated);

            return redirect('/admin/settings/notifications/templates/'.$template.'/edit')
                ->with('status', 'Notification template draft saved.');
        }

        $result = $manageNotificationTemplatesService->saveAndApply($store, $template, $validated);

        if ($result['errors'] !== []) {
            return back()
                ->withInput()
                ->withErrors($result['errors']);
        }

        return redirect('/admin/settings/notifications/templates')
            ->with('status', 'Notification template saved and applied.');
    }

    public function resetTemplate(
        string $template,
        Request $request,
        AdminStoreResolver $adminStoreResolver,
        ManageNotificationTemplatesService $manageNotificationTemplatesService,
    ): RedirectResponse {
        $store = $this->resolveStore($request, $adminStoreResolver);
        $manageNotificationTemplatesService->resetToDefault($store, $template);

        return redirect('/admin/settings/notifications/templates')
            ->with('status', 'Template reset to platform default.');
    }

    private function resolveStore(Request $request, AdminStoreResolver $adminStoreResolver): Store
    {
        $store = $adminStoreResolver->resolve($request->user());

        if (! $store instanceof Store) {
            abort(403);
        }

        return $store;
    }
}
