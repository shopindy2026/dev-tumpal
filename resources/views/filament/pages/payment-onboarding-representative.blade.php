<x-filament-panels::page>
    <div class="space-y-6">
        @include('filament.pages.payment-onboarding.partials.stepper', ['steps' => $steps, 'currentStepKey' => $currentStepKey])

        <form method="POST" action="{{ route('admin.settings.payments.onboarding.representative.store') }}" class="grid gap-6" novalidate>
            @csrf

            <x-filament::section heading="Representative details" description="Capture the person-in-charge details required for business verification and later document checks.">
                <div class="grid gap-6 md:grid-cols-2">
                    <div class="grid gap-2 md:col-span-2">
                        <label for="full_name" class="text-sm font-medium text-gray-950 dark:text-white">Full name</label>
                        <x-filament::input.wrapper :valid="! $errors->has('full_name')">
                            <x-filament::input id="full_name" name="full_name" type="text" value="{{ old('full_name', data_get($representative, 'full_name', auth()->user()?->name)) }}" />
                        </x-filament::input.wrapper>
                        <p class="text-xs text-gray-500 dark:text-gray-400">Use the full legal name of the person responsible for payment verification.</p>
                        @error('full_name') <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p> @enderror
                    </div>

                    <div class="grid gap-2">
                        <label for="email" class="text-sm font-medium text-gray-950 dark:text-white">Email</label>
                        <x-filament::input.wrapper :valid="! $errors->has('email')">
                            <x-filament::input id="email" name="email" type="email" value="{{ old('email', data_get($representative, 'email', auth()->user()?->email)) }}" />
                        </x-filament::input.wrapper>
                        <p class="text-xs text-gray-500 dark:text-gray-400">Use an email that the representative can access during verification.</p>
                        @error('email') <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p> @enderror
                    </div>

                    <div class="grid gap-2">
                        <label for="phone" class="text-sm font-medium text-gray-950 dark:text-white">Phone</label>
                        <x-filament::input.wrapper :valid="! $errors->has('phone')">
                            <x-filament::input id="phone" name="phone" type="text" value="{{ old('phone', data_get($representative, 'phone')) }}" />
                        </x-filament::input.wrapper>
                        <p class="text-xs text-gray-500 dark:text-gray-400">Use the direct phone number for the person-in-charge.</p>
                        @error('phone') <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p> @enderror
                    </div>

                    <div class="grid gap-2">
                        <label for="role_title" class="text-sm font-medium text-gray-950 dark:text-white">Role / title</label>
                        <x-filament::input.wrapper :valid="! $errors->has('role_title')">
                            <x-filament::input id="role_title" name="role_title" type="text" value="{{ old('role_title', data_get($representative, 'role_title', 'Store admin')) }}" />
                        </x-filament::input.wrapper>
                        <p class="text-xs text-gray-500 dark:text-gray-400">Describe the representative’s relationship to the business.</p>
                        @error('role_title') <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p> @enderror
                    </div>

                    <div class="grid gap-2">
                        <label for="date_of_birth" class="text-sm font-medium text-gray-950 dark:text-white">Date of birth</label>
                        <x-filament::input.wrapper :valid="! $errors->has('date_of_birth')">
                            <x-filament::input id="date_of_birth" name="date_of_birth" type="date" value="{{ old('date_of_birth', data_get($representative, 'date_of_birth')?->format('Y-m-d')) }}" />
                        </x-filament::input.wrapper>
                        <p class="text-xs text-gray-500 dark:text-gray-400">Use the representative’s date of birth exactly as it appears on official documents.</p>
                        @error('date_of_birth') <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p> @enderror
                    </div>

                    <div class="grid gap-2">
                        <label for="nationality" class="text-sm font-medium text-gray-950 dark:text-white">Nationality</label>
                        <x-filament::input.wrapper :valid="! $errors->has('nationality')">
                            <x-filament::input.select id="nationality" name="nationality">
                                <option value="">Choose a country</option>
                                @foreach ($countryOptions as $value => $label)
                                    <option value="{{ $value }}" @selected(old('nationality', data_get($representative, 'nationality')) === $value)>{{ $label }}</option>
                                @endforeach
                            </x-filament::input.select>
                        </x-filament::input.wrapper>
                        <p class="text-xs text-gray-500 dark:text-gray-400">Choose the nationality used on the representative’s identity document.</p>
                        @error('nationality') <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p> @enderror
                    </div>

                    <div class="grid gap-2">
                        <label for="id_document_type" class="text-sm font-medium text-gray-950 dark:text-white">ID document type</label>
                        <x-filament::input.wrapper :valid="! $errors->has('id_document_type')">
                            <x-filament::input id="id_document_type" name="id_document_type" type="text" value="{{ old('id_document_type', data_get($representative, 'id_document_type')) }}" />
                        </x-filament::input.wrapper>
                        <p class="text-xs text-gray-500 dark:text-gray-400">For example, national ID card or passport.</p>
                        @error('id_document_type') <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p> @enderror
                    </div>

                    <div class="grid gap-2">
                        <label for="id_document_number" class="text-sm font-medium text-gray-950 dark:text-white">ID document number</label>
                        <x-filament::input.wrapper :valid="! $errors->has('id_document_number')">
                            <x-filament::input id="id_document_number" name="id_document_number" type="text" value="{{ old('id_document_number', data_get($representative, 'id_document_number')) }}" />
                        </x-filament::input.wrapper>
                        <p class="text-xs text-gray-500 dark:text-gray-400">Enter the number exactly as shown on the representative’s document.</p>
                        @error('id_document_number') <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p> @enderror
                    </div>
                </div>
            </x-filament::section>

            <div class="flex flex-wrap gap-3">
                <x-filament::button type="submit" name="intent" value="save_draft" color="gray" outlined>Save draft</x-filament::button>
                <x-filament::button type="submit" name="intent" value="save_continue">Save &amp; continue</x-filament::button>
                <x-filament::button tag="a" href="{{ url('/admin/settings/payments/onboarding/address') }}" color="gray" outlined>Back</x-filament::button>
            </div>
        </form>
    </div>
</x-filament-panels::page>
