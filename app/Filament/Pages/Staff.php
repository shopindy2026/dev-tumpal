<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Filament\Widgets\StaffOverviewStats;
use App\Models\Store;
use App\Models\StoreUser;
use App\Services\MerchantAccessService;
use App\Services\MerchantStaffManagementService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\Size;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Filament\Widgets\Widget;
use Filament\Widgets\WidgetConfiguration;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class Staff extends Page implements HasActions, HasForms, HasTable
{
    use InteractsWithActions;
    use InteractsWithAdminStore;
    use InteractsWithForms;
    use InteractsWithTable;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $navigationLabel = 'Staff';

    protected static string|\UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 6;

    protected static ?string $slug = 'settings/staff';

    protected static ?string $modulePermission = MerchantAccessService::MODULE_STAFF;

    protected string $view = 'filament.pages.staff';

    #[Locked]
    public ?Store $store = null;

    /**
     * @var array<string, mixed>
     */
    public array $inviteData = [];

    public function mount(): void
    {
        $this->store = $this->resolveAdminStore();

        if (! $this->store instanceof Store) {
            $this->redirectRoute('admin.create-store', navigate: true);

            return;
        }

        $this->tableSearch = trim((string) request()->query('search', (string) request()->query('tableSearch', '')));

        $role = trim((string) request()->query('role', ''));
        $this->tableFilters = array_filter([
            'role' => $role !== '' ? ['value' => $role] : null,
        ]);

        $this->form->fill([
            'email' => '',
            'role' => StoreUser::ROLE_STAFF,
            'permissions' => [],
        ]);

        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return __('merchant.pages.staff.title');
    }

    public function getSubheading(): ?string
    {
        return __('merchant.pages.staff.subheading');
    }

    public function getMaxContentWidth(): Width
    {
        return Width::SevenExtraLarge;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('backToSettings')
                ->label('Back to Settings')
                ->icon('heroicon-o-arrow-left')
                ->color('gray')
                ->outlined()
                ->size(Size::Small)
                ->url(Settings::getUrl()),
            Action::make('addTeamMember')
                ->label('Add team member')
                ->icon('heroicon-m-plus')
                ->color('gray')
                ->outlined()
                ->alpineClickHandler(
                    "document.getElementById('staff-invite-form')?.scrollIntoView({ behavior: 'smooth', block: 'start' })"
                ),
        ];
    }

    /**
     * @return array<class-string<Widget>|WidgetConfiguration>
     */
    protected function getHeaderWidgets(): array
    {
        return [
            StaffOverviewStats::make([
                'summary' => $this->summary(),
            ]),
        ];
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return 12;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query($this->membersTableQuery())
            ->heading('Team members table')
            ->description('Manage who can access this store and what they can see.')
            ->defaultSort('updated_at', 'desc')
            ->searchPlaceholder('Search')
            ->columns([
                TextColumn::make('user.name')
                    ->label('Name')
                    ->state(fn (StoreUser $record): string => $record->user?->name ?? 'Unknown user')
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        $like = '%'.trim($search).'%';

                        return $query->where(function (Builder $builder) use ($like): void {
                            $builder
                                ->whereHas('user', fn (Builder $userQuery) => $userQuery->where('name', 'like', $like))
                                ->orWhereHas('user', fn (Builder $userQuery) => $userQuery->where('email', 'like', $like));
                        });
                    })
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('updated_at', $direction))
                    ->weight(FontWeight::SemiBold),
                TextColumn::make('user.email')
                    ->label('Email')
                    ->state(fn (StoreUser $record): string => $record->user?->email ?? 'Unknown email'),
                TextColumn::make('role')
                    ->label('Role')
                    ->badge()
                    ->formatStateUsing(fn (string $state, StoreUser $record): string => $record->isAdmin() ? 'Store Admin' : 'Staff')
                    ->color(fn (string $state, StoreUser $record): string => $record->isAdmin() ? 'primary' : 'gray'),
                TextColumn::make('status')
                    ->label('Status')
                    ->state('Active')
                    ->badge()
                    ->color('success'),
                TextColumn::make('access_summary')
                    ->label('Access summary')
                    ->state(fn (StoreUser $record): string => $this->staffManagementService()->accessSummary($record)),
                TextColumn::make('updated_at')
                    ->label('Last updated')
                    ->since()
                    ->sinceTooltip()
                    ->sortable(),
            ])
            ->filters([
                Filter::make('role')
                    ->label('Role')
                    ->schema([
                        Select::make('value')
                            ->label('Role')
                            ->options([
                                StoreUser::ROLE_ADMIN => 'Store Admin',
                                StoreUser::ROLE_STAFF => 'Staff',
                            ])
                            ->native(false)
                            ->placeholder('All roles'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $value = (string) ($data['value'] ?? '');

                        return in_array($value, [StoreUser::ROLE_ADMIN, StoreUser::ROLE_STAFF], true)
                            ? $query->where('role', $value)
                            : $query;
                    })
                    ->indicateUsing(function (array $data): ?string {
                        $value = (string) ($data['value'] ?? '');

                        return match ($value) {
                            StoreUser::ROLE_ADMIN => 'Role: Store Admin',
                            StoreUser::ROLE_STAFF => 'Role: Staff',
                            default => null,
                        };
                    }),
            ], layout: FiltersLayout::Dropdown)
            ->filtersFormColumns(2)
            ->recordUrl(fn (StoreUser $record): string => EditStaffMember::getUrl(['member' => $record->id]))
            ->recordActions([
                ActionGroup::make([
                    Action::make('editAccess')
                        ->label('Edit access')
                        ->icon('heroicon-m-pencil-square')
                        ->url(fn (StoreUser $record): string => EditStaffMember::getUrl(['member' => $record->id])),
                    Action::make('remove')
                        ->label('Remove')
                        ->icon('heroicon-m-trash')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->action(function (StoreUser $record): void {
                            $this->removeMember($record);
                        }),
                ])
                    ->iconButton()
                    ->icon('heroicon-m-ellipsis-vertical')
                    ->tooltip('Actions'),
            ])
            ->emptyStateHeading('No team members yet')
            ->emptyStateDescription('Add your first staff member to share access for this store.')
            ->paginationPageOptions([10, 25, 50])
            ->striped();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('inviteData')
            ->components([
                Section::make('Invite or add staff')
                    ->description('Add an existing merchant account to this store and choose the access level.')
                    ->schema([
                        TextInput::make('email')
                            ->label('Email')
                            ->email()
                            ->required()
                            ->maxLength(255)
                            ->placeholder('team@example.com'),
                        Select::make('role')
                            ->label('Role')
                            ->options([
                                StoreUser::ROLE_STAFF => 'Staff',
                                StoreUser::ROLE_ADMIN => 'Store Admin',
                            ])
                            ->required()
                            ->native(false)
                            ->default(StoreUser::ROLE_STAFF)
                            ->live(),
                        CheckboxList::make('permissions')
                            ->label('Allowed modules')
                            ->options($this->staffManagementService()->permissionOptions())
                            ->columns(2)
                            ->gridDirection('row')
                            ->visible(fn (Get $get): bool => $get('role') === StoreUser::ROLE_STAFF)
                            ->helperText('Choose the merchant modules this staff member can access in this store.'),
                        Placeholder::make('admin_access_note')
                            ->hiddenLabel()
                            ->content('Store Admin ignores staff module toggles and keeps full access across merchant admin.')
                            ->visible(fn (Get $get): bool => $get('role') === StoreUser::ROLE_ADMIN),
                        Actions::make([
                            Action::make('save')
                                ->label('Save')
                                ->action(function (): void {
                                    $this->inviteMember();
                                }),
                        ])->fullWidth(),
                    ]),
                Section::make('Staff permission model note')
                    ->description('How roles and module visibility work in this store.')
                    ->schema([
                        Callout::make('Store Admin has full access.')
                            ->description('Staff only sees modules allowed by this store, and some sensitive areas remain restricted to Store Admin only.')
                            ->icon('heroicon-o-information-circle'),
                    ]),
                Section::make('Actions and safety note')
                    ->description('Important guardrails for team changes.')
                    ->schema([
                        Callout::make('Changes affect access to this store only.')
                            ->description('At least one Store Admin must remain, and direct page access is re-evaluated after access changes.')
                            ->icon('heroicon-o-exclamation-triangle')
                            ->danger(),
                    ]),
            ]);
    }

    public function inviteMember(): void
    {
        $data = $this->form->getState();

        try {
            $this->staffManagementService()->addMember(
                $this->storeOrFail(),
                (string) ($data['email'] ?? ''),
                (string) ($data['role'] ?? StoreUser::ROLE_STAFF),
                (array) ($data['permissions'] ?? []),
            );
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages($exception->errors());
        }

        Notification::make()
            ->success()
            ->title('Team member added.')
            ->send();

        $this->form->fill([
            'email' => '',
            'role' => StoreUser::ROLE_STAFF,
            'permissions' => [],
        ]);

        $this->redirect('/admin/settings/staff', navigate: true);
    }

    private function removeMember(StoreUser $member): void
    {
        try {
            $this->staffManagementService()->removeMember($this->storeOrFail(), $member);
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

    /**
     * @return Builder<StoreUser>
     */
    private function membersTableQuery(): Builder
    {
        return StoreUser::query()
            ->where('store_id', $this->storeId())
            ->with('user')
            ->orderByRaw("case when role = 'admin' then 0 else 1 end");
    }

    /**
     * @return array{total_admins: int, total_staff: int, active_team_members: int, pending_invites: int}
     */
    private function summary(): array
    {
        return $this->staffManagementService()->summary($this->storeOrFail());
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

    private function storeId(): int
    {
        return $this->storeOrFail()->id;
    }

    private function staffManagementService(): MerchantStaffManagementService
    {
        return app(MerchantStaffManagementService::class);
    }
}
