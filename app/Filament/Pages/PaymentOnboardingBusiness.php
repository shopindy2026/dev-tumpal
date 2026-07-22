<?php

namespace App\Filament\Pages;

use App\Models\MerchantPaymentOnboardingDocument;
use App\Models\MerchantPaymentPlatformReview;
use App\Models\Store;
use App\Services\EnsureStorePaymentCoreDefaultsService;
use App\Services\MerchantPaymentOnboardingBusinessSaveService;
use App\Services\MerchantPaymentOnboardingReadService;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Size;
use Filament\Support\Enums\Width;
use Illuminate\Validation\ValidationException;

class PaymentOnboardingBusiness extends BasePaymentOnboardingPage implements HasActions, HasForms
{
    use InteractsWithActions;
    use InteractsWithForms;

    protected static ?string $slug = 'settings/payments/onboarding/business';

    protected string $view = 'filament.pages.payment-onboarding-business';

    /**
     * @var array<string, mixed>
     */
    public array $data = [];

    public function mount(
        EnsureStorePaymentCoreDefaultsService $paymentCoreDefaultsService,
        MerchantPaymentOnboardingReadService $merchantPaymentOnboardingReadService,
    ): void {
        parent::mount($paymentCoreDefaultsService, $merchantPaymentOnboardingReadService);

        if ($this->store === null) {
            return;
        }

        $this->form->fill([
            'business_name' => data_get($this->state, 'profile.business_name'),
            'business_email' => data_get($this->state, 'profile.business_email', $this->store?->contact_email),
            'ktp_number' => data_get($this->state, 'profile.ktp_number'),
            'ktp_photo' => null,
            'ktp_selfie_photo' => null,
        ]);
    }

    public function getTitle(): string
    {
        return 'Business profile';
    }

    public function getSubheading(): ?string
    {
        return 'Enter the public business identity and local KYC details for platform review.';
    }

    public function getMaxContentWidth(): Width
    {
        return Width::SevenExtraLarge;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('backToPayments')
                ->label('Back to Payments')
                ->icon('heroicon-o-arrow-left')
                ->color('gray')
                ->outlined()
                ->size(Size::Small)
                ->url(Payments::getUrl()),
        ];
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Grid::make([
                    'default' => 1,
                    'xl' => 5,
                ])->schema([
                    Section::make('Business profile')
                        ->description('Enter the public business identity first. Complete the local KYC details Shopindy needs for platform review.')
                        ->schema([
                            ...$this->reviewCallout(),
                            Grid::make([
                                'default' => 1,
                                'md' => 2,
                            ])->schema([
                                TextInput::make('business_name')
                                    ->label('Business name')
                                    ->required()
                                    ->maxLength(120)
                                    ->disabled(fn (): bool => $this->isBusinessProfileLocked())
                                    ->helperText('Use the public business name your customers should recognize.'),
                                TextInput::make('business_email')
                                    ->label('Business email')
                                    ->email()
                                    ->required()
                                    ->maxLength(255)
                                    ->disabled(fn (): bool => $this->isBusinessProfileLocked())
                                    ->helperText('This email is used by Shopindy when creating and managing your payment account.'),
                                TextInput::make('ktp_number')
                                    ->label('No KTP')
                                    ->required()
                                    ->maxLength(80)
                                    ->disabled(fn (): bool => $this->isBusinessProfileLocked())
                                    ->helperText('This stays on Shopindy for platform admin review and is not sent to Xendit.'),
                                Placeholder::make('ktp_document_note')
                                    ->label('Current document status')
                                    ->content(fn (): string => $this->documentStatusSummary())
                                    ->columnSpanFull(),
                                FileUpload::make('ktp_photo')
                                    ->label('Foto KTP')
                                    ->required(fn (): bool => ! $this->hasExistingDocument(MerchantPaymentOnboardingDocument::TYPE_KTP_PHOTO))
                                    ->image()
                                    ->imageEditor(false)
                                    ->storeFiles(false)
                                    ->acceptedFileTypes([
                                        'image/jpeg',
                                        'image/png',
                                    ])
                                    ->disabled(fn (): bool => $this->isBusinessProfileLocked())
                                    ->openable()
                                    ->downloadable()
                                    ->helperText($this->documentHelperText(MerchantPaymentOnboardingDocument::TYPE_KTP_PHOTO, 'Upload the KTP photo for platform review.')),
                                FileUpload::make('ktp_selfie_photo')
                                    ->label('Foto KTP dengan selfie')
                                    ->required(fn (): bool => ! $this->hasExistingDocument(MerchantPaymentOnboardingDocument::TYPE_KTP_SELFIE_PHOTO))
                                    ->image()
                                    ->imageEditor(false)
                                    ->storeFiles(false)
                                    ->acceptedFileTypes([
                                        'image/jpeg',
                                        'image/png',
                                    ])
                                    ->disabled(fn (): bool => $this->isBusinessProfileLocked())
                                    ->openable()
                                    ->downloadable()
                                    ->helperText($this->documentHelperText(MerchantPaymentOnboardingDocument::TYPE_KTP_SELFIE_PHOTO, 'Upload the selfie with KTP for platform review.')),
                            ]),
                            Actions::make([
                                Action::make('saveDraft')
                                    ->label('Save draft')
                                    ->color('gray')
                                    ->outlined()
                                    ->visible(fn (): bool => ! $this->isBusinessProfileLocked())
                                    ->action(function (): void {
                                        $this->saveDraft();
                                    }),
                                Action::make('submitForApproval')
                                    ->label('Submit for approval')
                                    ->visible(fn (): bool => ! $this->isBusinessProfileLocked())
                                    ->action(function (): void {
                                        $this->submitForApproval();
                                    }),
                            ])->fullWidth(),
                        ])
                        ->columnSpan([
                            'xl' => 3,
                        ]),
                    Section::make('Submission guidance')
                        ->description('Keep the merchant-facing expectations calm and explicit before approval.')
                        ->schema([
                            Placeholder::make('draft_status')
                                ->label('Current progress')
                                ->content(fn (): string => (string) data_get($this->state, 'summary.paymentStatus.label', 'Draft')),
                            Placeholder::make('provider_note')
                                ->label('Provider note')
                                ->content('KTP details and uploads stay on Shopindy for platform review and are not sent in the initial Xendit account provisioning request.'),
                            Placeholder::make('next_step')
                                ->label('What happens next')
                                ->content(fn (): string => $this->isBusinessProfileLocked()
                                    ? 'This business profile is locked unless platform review asks for changes.'
                                    : 'Save draft to keep working later, or submit for approval once the business profile and KTP evidence are complete.'),
                        ])
                        ->columnSpan([
                            'xl' => 2,
                        ]),
                ]),
            ]);
    }

    public function saveDraft(): void
    {
        $this->saveWithIntent('save_draft');
    }

    public function submitForApproval(): void
    {
        $this->saveWithIntent('submit_for_approval');
    }

    protected function currentStepKey(): string
    {
        return 'business';
    }

    /**
     * @return array<int, Callout>
     */
    private function reviewCallout(): array
    {
        $note = data_get($this->state, 'summary.platformReviewNote');

        if (! filled($note)) {
            return [];
        }

        return [
            Callout::make('Needs action')
                ->description((string) $note)
                ->icon('heroicon-o-exclamation-circle')
                ->danger(),
        ];
    }

    private function isBusinessProfileLocked(): bool
    {
        return in_array($this->platformReviewStatus(), [
            MerchantPaymentPlatformReview::STATUS_PENDING,
            MerchantPaymentPlatformReview::STATUS_APPROVED,
        ], true);
    }

    private function platformReviewStatus(): ?string
    {
        $status = data_get($this->state, 'platformReview.status');

        return is_string($status) && $status !== '' ? $status : null;
    }

    private function saveWithIntent(string $intent): void
    {
        try {
            $result = app(MerchantPaymentOnboardingBusinessSaveService::class)->save(
                $this->storeOrFail(),
                $this->data,
                auth()->user(),
                $intent,
            );
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages($exception->errors());
        }

        Notification::make()
            ->success()
            ->title($result['status'])
            ->send();

        $this->redirect($result['redirect'], navigate: true);
    }

    private function documentHelperText(string $type, string $fallback): string
    {
        return $this->hasExistingDocument($type)
            ? $fallback.' A file has already been uploaded.'
            : $fallback;
    }

    private function documentStatusSummary(): string
    {
        $ktpPhoto = $this->hasExistingDocument(MerchantPaymentOnboardingDocument::TYPE_KTP_PHOTO) ? 'Uploaded' : 'Not uploaded yet';
        $ktpSelfie = $this->hasExistingDocument(MerchantPaymentOnboardingDocument::TYPE_KTP_SELFIE_PHOTO) ? 'Uploaded' : 'Not uploaded yet';

        return "Foto KTP: {$ktpPhoto} | Foto KTP dengan selfie: {$ktpSelfie}";
    }

    private function documentFileReference(string $type): ?string
    {
        $document = collect((array) data_get($this->state, 'documents', []))
            ->firstWhere('type', $type);

        $reference = data_get($document, 'file_reference');

        return is_string($reference) && $reference !== '' ? $reference : null;
    }

    private function hasExistingDocument(string $type): bool
    {
        return $this->documentFileReference($type) !== null;
    }

    private function storeOrFail(): Store
    {
        return $this->currentStoreOrFail();
    }
}
