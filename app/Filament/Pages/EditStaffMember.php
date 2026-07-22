<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Models\Store;
use App\Models\StoreUser;
use App\Services\MerchantAccessService;
use App\Services\MerchantStaffManagementService;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Pages\PageConfiguration;
use Filament\Panel;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Size;
use Filament\Support\Enums\Width;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class EditStaffMember extends Page implements HasActions, HasForms
{
    use InteractsWithActions;
    use InteractsWithAdminStore;
    use InteractsWithForms;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'settings/staff/{member}/edit';

    protected static ?string $modulePermission = MerchantAccessService::MODULE_STAFF;

    protected string $view = 'filament.pages.edit-staff-member';

    #[Locked]
    public ?Store $store = null;

    #[Locked]
    public ?StoreUser $memberRecord = null;

    /**
     * @var array<string, mixed>
     */
    public array $data = [];

    public static function routes(Panel $panel, ?PageConfiguration $configuration = null): void
    {
        $middleware = static::getRouteMiddleware($panel);

        if ($configuration) {
            $middleware = [
                ...$middleware,
                "page-configuration:{$configuration->getKey()}",
            ];
        }

        Route::get(static::getRoutePath($panel), static::class)
            ->middleware($middleware)
            ->withoutMiddleware(static::getWithoutRouteMiddleware($panel))
            ->whereNumber('member')
            ->name(static::getRelativeRouteName($panel));
    }

    public function mount(string $member): void
    {
        $this->store = $this->resolveAdminStore();

        if (! $this->store instanceof Store) {
            $this->redirectRoute('admin.create-store', navigate: true);

            return;
        }

        $this->memberRecord = StoreUser::query()
            ->with('user', 'store')
            ->where('store_id', $this->store->id)
            ->whereKey($member)
            ->firstOrFail();

        $this->form->fill([
            'role' => $this->memberRecord->role,
            'permissions' => $this->memberRecord->permissions_json ?? [],
        ]);

        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return 'Edit staff access';
    }

    public function getSubheading(): ?string
    {
        return 'Update this team member’s role and allowed modules.';
    }

    public function getMaxContentWidth(): Width
    {
        return Width::SevenExtraLarge;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('backToStaff')
                ->label('Back to Staff')
                ->icon('heroicon-o-arrow-left')
                ->color('gray')
                ->outlined()
                ->size(Size::Small)
                ->url(Staff::getUrl()),
            Action::make('cancel')
                ->label('Cancel')
                ->color('gray')
                ->outlined()
                ->url(Staff::getUrl()),
            Action::make('removeFromStore')
                ->label('Remove from store')
                ->icon('heroicon-m-trash')
                ->color('danger')
                ->requiresConfirmation()
                ->action(function (): void {
                    $this->removeMember();
                }),
        ];
    }

    public function memberIdentityContent(Schema $schema): Schema
    {
        return $schema
            ->record($this->memberRecord)
            ->components([
                Section::make('Member identity')
                    ->description('Review who this membership belongs to before changing access.')
                    ->schema([
                        Grid::make(2)->schema([
                            TextEntry::make('member_name')
                                ->label('Name')
                                ->state(fn (): string => $this->memberRecord?->user?->name ?? 'Unknown user'),
                            TextEntry::make('member_email')
                                ->label('Email')
                                ->state(fn (): string => $this->memberRecord?->user?->email ?? 'Unknown email'),
                            TextEntry::make('member_status')
                                ->label('Current status')
                                ->state('Active'),
                            TextEntry::make('member_store')
                                ->label('Current store')
                                ->state(fn (): string => $this->store?->name ?? 'Unknown store'),
                        ]),
                    ]),
            ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Grid::make([
                    'default' => 1,
                    'xl' => 3,
                ])->schema([
                    Section::make('Role settings')
                        ->description('Choose whether this team member should have full store access or staff-only module access.')
                        ->schema([
                            Select::make('role')
                                ->label('Role')
                                ->options([
                                    StoreUser::ROLE_STAFF => 'Staff',
                                    StoreUser::ROLE_ADMIN => 'Store Admin',
                                ])
                                ->required()
                                ->native(false)
                                ->live(),
                        ])
                        ->columnSpan([
                            'xl' => 2,
                        ]),
                    Section::make('Sensitive module note')
                        ->description('Some areas stay admin-only even when staff has module access elsewhere.')
                        ->schema([
                            Callout::make('Domains, Payments, Billing, and Staff Management are restricted to Store Admin.')
                                ->description('Additional sensitive settings may also remain admin-only.')
                                ->icon('heroicon-o-exclamation-triangle')
                                ->danger(),
                        ])
                        ->columnSpan(1),
                    Section::make('Staff module permissions')
                        ->description('These toggles apply only when the member is using the Staff role.')
                        ->schema([
                            CheckboxList::make('permissions')
                                ->label('Allowed modules')
                                ->options($this->staffManagementService()->permissionOptions())
                                ->columns(2)
                                ->visible(fn (Get $get): bool => $get('role') === StoreUser::ROLE_STAFF),
                            Placeholder::make('admin_role_note')
                                ->hiddenLabel()
                                ->content('Store Admin ignores staff module toggles and keeps full access across merchant admin.')
                                ->visible(fn (Get $get): bool => $get('role') === StoreUser::ROLE_ADMIN),
                        ])
                        ->columnSpan([
                            'xl' => 2,
                        ]),
                    Section::make('Actions')
                        ->description('Save this membership for the current store only.')
                        ->schema([
                            Actions::make([
                                Action::make('save')
                                    ->label('Save')
                                    ->action(function (): void {
                                        $this->save();
                                    }),
                            ])->fullWidth(),
                        ])
                        ->columnSpan(1),
                ]),
            ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();

        try {
            $this->memberRecord = $this->staffManagementService()->updateMember(
                $this->storeOrFail(),
                $this->memberOrFail(),
                (string) ($data['role'] ?? StoreUser::ROLE_STAFF),
                (array) ($data['permissions'] ?? []),
            );
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages($exception->errors());
        }

        Notification::make()
            ->success()
            ->title('Team access updated.')
            ->send();

        $this->redirect('/admin/settings/staff/'.$this->memberRecord->id.'/edit', navigate: true);
    }

    private function removeMember(): void
    {
        try {
            $this->staffManagementService()->removeMember($this->storeOrFail(), $this->memberOrFail());
        } catch (ValidationException $exception) {
            Notification::make()
                ->danger()
                ->title(collect($exception->errors())->flatten()->first() ?: 'Unable to remove this team member.')
                ->send();

            return;
        }

        Notification::make()
            ->success()
            ->title('Team member removed from this store.')
            ->send();

        $this->redirect('/admin/settings/staff', navigate: true);
    }

    private function storeOrFail(): Store
    {
        return $this->currentStoreOrFail();
    }

    private function currentStoreOrFail(): Store
    {
        if (! $this->store instanceof Store) {
            abort(404);
        }

        $store = $this->resolveAdminStore();

        abort_unless(
            $store instanceof Store
                && $store->id === $this->store->id,
            404,
        );

        $this->store = $store;

        return $store;
    }

    private function memberOrFail(): StoreUser
    {
        if (! $this->memberRecord instanceof StoreUser) {
            abort(404);
        }

        $store = $this->currentStoreOrFail();
        $member = StoreUser::query()
            ->with('user', 'store')
            ->where('store_id', $store->id)
            ->whereKey($this->memberRecord->id)
            ->first();

        abort_unless($member instanceof StoreUser, 404);

        $this->memberRecord = $member;

        return $member;
    }

    private function staffManagementService(): MerchantStaffManagementService
    {
        return app(MerchantStaffManagementService::class);
    }
}
