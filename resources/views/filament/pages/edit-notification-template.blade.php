<x-filament-panels::page>
    @php
        $form = $editor['form'];
        $variableGroups = $editor['variable_groups'];
        $sampleVariables = app(\App\Services\RenderNotificationTemplateService::class)->previewSampleVariables();
        $previewJson = json_encode($sampleVariables, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
    @endphp

    <div
        class="max-w-5xl space-y-6"
        x-data="{
            subject: @js((string) ($form['subject'] ?? '')),
            body: @js((string) ($form['body'] ?? '')),
            isActive: @js((bool) ($form['is_active'] ?? true)),
            render(content) {
                let rendered = content ?? '';
                const vars = {{ $previewJson }};
                Object.entries(vars).forEach(([key, value]) => {
                    rendered = rendered.replaceAll('{{' + key + '}}', value);
                    rendered = rendered.replaceAll('{{ ' + key + ' }}', value);
                });
                return rendered;
            },
            insertVariable(target, variable) {
                const token = '{{' + variable + '}}';
                if (target === 'subject') {
                    this.subject += (this.subject.length ? ' ' : '') + token;
                    return;
                }
                this.body += (this.body.length ? ' ' : '') + token;
            }
        }"
    >
        <x-filament::section heading="Template identity" description="Review the fixed identity for this notification template.">
            <dl class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Event</dt>
                    <dd class="mt-1 text-sm font-medium text-gray-950 dark:text-white">{{ $editor['event_label'] }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Audience</dt>
                    <dd class="mt-1 text-sm font-medium text-gray-950 dark:text-white">{{ $editor['audience_label'] }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Channel</dt>
                    <dd class="mt-1 text-sm font-medium text-gray-950 dark:text-white">{{ $editor['channel_label'] }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Language</dt>
                    <dd class="mt-1 text-sm font-medium text-gray-950 dark:text-white">{{ $editor['language_label'] }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Source</dt>
                    <dd class="mt-1 text-sm font-medium text-gray-950 dark:text-white">{{ $editor['source'] }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Effective status</dt>
                    <dd class="mt-1"><x-filament::badge :color="$editor['is_active'] ? 'success' : 'gray'">{{ $editor['status'] }}</x-filament::badge></dd>
                </div>
            </dl>
            @if ($editor['has_unapplied_draft'])
                <div class="mt-4 rounded-xl border border-warning-300/60 bg-warning-50 px-4 py-3 text-sm text-warning-900 dark:border-warning-500/30 dark:bg-warning-500/10 dark:text-warning-100">
                    An unapplied draft is saved for this template. Future messages still use the currently effective template until you choose Save and apply.
                </div>
            @endif
        </x-filament::section>

        <form method="POST" action="{{ route('admin.settings.notifications.templates.save', ['template' => $editor['route_key']]) }}" class="space-y-6" novalidate>
            @csrf
            <x-filament::section heading="Activation and channel settings" description="Choose whether this effective store template is active for future messages.">
                <input type="hidden" name="is_active" value="0">
                <label for="is_active" class="flex items-start justify-between gap-4 rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-900">
                    <div class="space-y-1">
                        <p class="text-sm font-semibold text-gray-950 dark:text-white">Active</p>
                        <p class="text-sm text-gray-500 dark:text-gray-400">If inactive, this store override stays explicit and future outbox rows will not use it.</p>
                    </div>
                    <x-filament::input.checkbox id="is_active" name="is_active" value="1" :checked="(bool) $form['is_active']" x-model="isActive" />
                </label>
            </x-filament::section>

            @if ($editor['is_email'])
                <x-filament::section heading="Email subject" description="Subject is required before you can apply an email template.">
                    <div class="space-y-2">
                        <label for="subject" class="text-sm font-medium text-gray-950 dark:text-white">Subject</label>
                        <x-filament::input.wrapper :valid="! $errors->has('subject')">
                            <x-filament::input id="subject" name="subject" type="text" maxlength="180" :value="$form['subject']" x-model="subject" />
                        </x-filament::input.wrapper>
                        @error('subject')
                            <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                        @enderror
                    </div>
                </x-filament::section>
            @endif

            <x-filament::section heading="Message body editor" description="Use the variable picker to insert supported placeholders. Only supported variables will be replaced.">
                <div class="space-y-2">
                    <label for="body" class="text-sm font-medium text-gray-950 dark:text-white">Body</label>
                    <x-filament::input.wrapper :valid="! $errors->has('body') && ! $errors->has('required_variables')">
                        <textarea id="body" name="body" rows="10" x-model="body" class="block min-h-40 w-full rounded-xl border-0 bg-transparent px-3 py-2 text-sm text-gray-950 outline-none ring-0 placeholder:text-gray-400 dark:text-white dark:placeholder:text-gray-500">{{ $form['body'] }}</textarea>
                    </x-filament::input.wrapper>
                    @error('body')
                        <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                    @enderror
                    @error('required_variables')
                        <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                    @enderror
                </div>
            </x-filament::section>

            <x-filament::section heading="Variable picker" description="Insert supported variables into the subject or body where needed.">
                <div class="space-y-4">
                    @foreach ($variableGroups as $groupLabel => $variables)
                        <div class="space-y-2">
                            <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ $groupLabel }}</p>
                            <div class="flex flex-wrap gap-2">
                                @foreach ($variables as $variable)
                                    @php($variableToken = '{{' . $variable . '}}')
                                    <button type="button" class="rounded-full border border-gray-300 px-3 py-1 text-xs font-medium text-gray-700 transition hover:border-primary-500 hover:text-primary-600 dark:border-white/10 dark:text-gray-300" @click="insertVariable('body', '{{ $variable }}')">{{ $variableToken }}</button>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                    @if ($editor['required_variables'] !== [])
                        @php($requiredVariableList = collect($editor['required_variables'])->map(fn ($variable) => '{{' . $variable . '}}')->implode(', '))
                        <div class="rounded-xl border border-warning-300/60 bg-warning-50 px-4 py-3 text-sm text-warning-900 dark:border-warning-500/30 dark:bg-warning-500/10 dark:text-warning-100">
                            Required variables for this template: {{ $requiredVariableList }}
                        </div>
                    @endif
                </div>
            </x-filament::section>

            <x-filament::section heading="Validation status" description="Save draft can keep incomplete work, while Save and apply enforces required fields and variables.">
                <div class="rounded-xl border px-4 py-3 text-sm {{ $editor['validation']['state'] === 'success' ? 'border-success-300/60 bg-success-50 text-success-900 dark:border-success-500/30 dark:bg-success-500/10 dark:text-success-100' : ($editor['validation']['state'] === 'danger' ? 'border-danger-300/60 bg-danger-50 text-danger-900 dark:border-danger-500/30 dark:bg-danger-500/10 dark:text-danger-100' : 'border-warning-300/60 bg-warning-50 text-warning-900 dark:border-warning-500/30 dark:bg-warning-500/10 dark:text-warning-100') }}">
                    {{ $editor['validation']['message'] }}
                </div>
            </x-filament::section>

            <x-filament::section id="live-preview" heading="Live preview" description="Preview-only sample data is used here to show how this message will look.">
                <div class="grid gap-4 lg:grid-cols-2">
                    @if ($editor['is_email'])
                        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-900">
                            <p class="text-xs font-semibold uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Subject preview</p>
                            <p class="mt-2 text-sm font-medium text-gray-950 dark:text-white" x-text="render(subject)">{{ $editor['preview_subject'] }}</p>
                        </div>
                    @endif
                    <div @class([
                        'rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-900',
                        'lg:col-span-1' => $editor['is_email'],
                        'lg:col-span-2' => ! $editor['is_email'],
                    ])>
                        <p class="text-xs font-semibold uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Message preview</p>
                        <pre class="mt-2 whitespace-pre-wrap break-words text-sm text-gray-700 dark:text-gray-200" x-text="render(body)">{{ $editor['preview_body'] }}</pre>
                    </div>
                </div>
            </x-filament::section>

            <x-filament::section heading="Test send" description="Test sending is not enabled yet for this store. Save and apply is available now, and a dedicated test-send path can be added later without changing the live template contract.">
                <div class="rounded-xl border border-gray-200 bg-gray-50 px-4 py-3 text-sm text-gray-600 dark:border-white/10 dark:bg-white/5 dark:text-gray-300">
                    Test sending is not available yet in this environment. Future messages will use the effective template after you choose Save and apply.
                </div>
            </x-filament::section>

            <x-filament::section heading="Actions" description="Save an unpublished draft, apply the template for future messages, or reset back to the platform default.">
                <input type="hidden" name="intent" value="draft" id="intent-field">
                <div class="flex flex-wrap items-center gap-3">
                    <x-filament::button type="submit" size="sm" x-on:click="$el.form.querySelector('#intent-field').value = 'draft'">Save draft</x-filament::button>
                    <x-filament::button type="submit" size="sm" color="success" x-on:click="$el.form.querySelector('#intent-field').value = 'apply'">Save and apply</x-filament::button>
                    @if ($editor['has_override'])
                        <x-filament::button type="submit" size="sm" color="danger" formaction="{{ route('admin.settings.notifications.templates.reset', ['template' => $editor['route_key']]) }}" onclick="return confirm('Reset this template to the platform default?');">Reset to default</x-filament::button>
                    @endif
                    <x-filament::button tag="a" size="sm" color="gray" :href="\App\Filament\Pages\NotificationTemplates::getUrl()">Cancel</x-filament::button>
                </div>
            </x-filament::section>
        </form>
    </div>
</x-filament-panels::page>
