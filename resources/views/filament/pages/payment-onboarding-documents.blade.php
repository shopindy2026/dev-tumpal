<x-filament-panels::page>
    <div class="space-y-6">
        @include('filament.pages.payment-onboarding.partials.stepper', ['steps' => $steps, 'currentStepKey' => $currentStepKey])

        <x-filament::section heading="Documents" description="Local uploads and provider-side document confirmation remain separate until the provider reports progress.">
            <div class="grid gap-4">
                @foreach ($documents as $document)
                    <article class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-white/5">
                        <div class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_auto] xl:items-start">
                            <div class="grid gap-2">
                                <div class="flex flex-wrap items-center gap-3">
                                    <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ $document['label'] }}</p>
                                </div>
                                <p class="text-sm text-gray-600 dark:text-gray-300">{{ $document['helper'] }}</p>
                                <div class="grid gap-3 md:grid-cols-2">
                                    <div class="rounded-2xl border border-gray-200 bg-gray-50 p-3 dark:border-white/10 dark:bg-white/5">
                                        <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">On platform</p>
                                        <div class="mt-2 flex items-center gap-2">
                                            <x-filament::badge :color="data_get($document, 'on_platform.color', 'gray')">{{ data_get($document, 'on_platform.label', 'Not uploaded') }}</x-filament::badge>
                                        </div>
                                        <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">File reference: {{ $document['file_reference'] ?? 'Not uploaded yet' }}</p>
                                    </div>
                                    <div class="rounded-2xl border border-gray-200 bg-gray-50 p-3 dark:border-white/10 dark:bg-white/5">
                                        <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">At provider</p>
                                        <div class="mt-2 flex items-center gap-2">
                                            <x-filament::badge :color="data_get($document, 'at_provider.color', 'gray')">{{ data_get($document, 'at_provider.label', 'Not yet sent to provider') }}</x-filament::badge>
                                        </div>
                                        <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">
                                            {{ data_get($document, 'provider_last_synced_at') ? 'Last checked '.$document['provider_last_synced_at']->format('Y-m-d H:i') : 'Provider submission has not been confirmed yet.' }}
                                        </p>
                                    </div>
                                </div>
                                @if (filled($document['rejection_reason']))
                                    <div class="rounded-2xl border border-danger-500/20 bg-danger-50 p-3 text-sm text-danger-900 dark:border-danger-400/20 dark:bg-danger-500/10 dark:text-danger-100">
                                        <span class="font-semibold">Platform rejection reason:</span> {{ $document['rejection_reason'] }}
                                    </div>
                                @endif
                                @if (filled($document['provider_rejection_reason']))
                                    <div class="rounded-2xl border border-danger-500/20 bg-danger-50 p-3 text-sm text-danger-900 dark:border-danger-400/20 dark:bg-danger-500/10 dark:text-danger-100">
                                        <span class="font-semibold">Provider rejection reason:</span> {{ $document['provider_rejection_reason'] }}
                                    </div>
                                @endif
                                <p class="text-sm font-medium text-primary-600 dark:text-primary-400">{{ $document['next_step'] }}</p>
                            </div>

                            <form method="POST" action="{{ route('admin.settings.payments.onboarding.documents.store') }}" enctype="multipart/form-data" class="grid min-w-[18rem] gap-3">
                                @csrf
                                <input type="hidden" name="document_type" value="{{ $document['type'] }}">
                                <div class="grid gap-2">
                                    <label for="document_file_{{ $loop->index }}" class="text-sm font-medium text-gray-950 dark:text-white">{{ in_array(data_get($document, 'at_provider.key'), ['rejected', 'handoff_required'], true) || $document['file_reference'] ? 'Replace file' : 'Upload file' }}</label>
                                    <x-filament::input.wrapper :valid="! $errors->has('document_file') && ! $errors->has('document_type')">
                                        <input id="document_file_{{ $loop->index }}" name="document_file" type="file" class="block w-full text-sm text-gray-700 file:mr-4 file:rounded-lg file:border-0 file:bg-primary-600 file:px-4 file:py-2 file:text-sm file:font-medium file:text-white hover:file:bg-primary-500 dark:text-gray-200" required>
                                    </x-filament::input.wrapper>
                                </div>
                                <x-filament::button type="submit">{{ in_array(data_get($document, 'at_provider.key'), ['rejected'], true) || $document['file_reference'] ? 'Replace file' : 'Upload' }}</x-filament::button>
                            </form>
                        </div>
                    </article>
                @endforeach
            </div>

            @error('document_type') <p class="mt-3 text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p> @enderror
            @error('document_file') <p class="mt-3 text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p> @enderror
        </x-filament::section>

        <div class="flex flex-wrap gap-3">
            <x-filament::button tag="a" href="{{ url('/admin/settings/payments/onboarding/review') }}">Save &amp; continue</x-filament::button>
            <x-filament::button tag="a" href="{{ url('/admin/settings/payments/onboarding/representative') }}" color="gray" outlined>Back</x-filament::button>
        </div>
    </div>
</x-filament-panels::page>
