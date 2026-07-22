@if (($missingRequirements ?? []) !== [])
    <div class="rounded-xl border border-warning-500/20 bg-warning-50 p-4 text-sm text-warning-900 dark:border-warning-400/20 dark:bg-warning-500/10 dark:text-warning-100">
        <p class="font-semibold">Missing requirements</p>
        <ul class="mt-2 space-y-2">
            @foreach ($missingRequirements as $requirement)
                <li>
                    <span class="font-medium">{{ data_get($requirement, 'label') }}:</span>
                    {{ data_get($requirement, 'description') }}
                    @if (filled(data_get($requirement, 'next_step')))
                        <div class="mt-1 text-xs uppercase tracking-[0.14em] text-warning-700 dark:text-warning-200">
                            Next step: {{ data_get($requirement, 'next_step') }}
                        </div>
                    @endif
                </li>
            @endforeach
        </ul>
    </div>
@else
    <div class="rounded-xl border border-success-500/20 bg-success-50 p-4 text-sm text-success-900 dark:border-success-400/20 dark:bg-success-500/10 dark:text-success-100">
        <p class="font-semibold">No missing requirements</p>
        <p class="mt-1">Your onboarding data is complete enough for review. Activation still depends on provider confirmation.</p>
    </div>
@endif
