<?php

namespace App\Filament\Resources\Users;

use App\Filament\Resources\Users\Pages\ManageUsers;
use App\Models\User;
use App\Services\AdminUserManagementService;
use App\Services\ContributorService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\BaseFileUpload;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Throwable;
use UnitEnum;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = '用户与权限';

    protected static ?string $navigationLabel = '用户管理';

    protected static ?string $modelLabel = '用户';

    protected static ?string $pluralModelLabel = '用户';

    protected static ?int $navigationSort = 10;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('contributorProfile');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(['default' => 1, 'sm' => 2])
            ->components([
                Hidden::make('profile_version')->rules(fn (): array => app(\App\Services\UserProfileUpdates::class)->versionRules()),
                Section::make('基本资料')->columns(['default' => 1, 'sm' => 2])->columnSpanFull()->schema([
                    TextInput::make('name')
                        ->label('昵称')
                        ->required()
                        ->maxLength(255),
                    TextInput::make('email')
                        ->label('邮箱')
                        ->email()
                        ->required(fn (?User $record): bool => $record === null || filled($record->email))
                        ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? $state : null)
                        ->maxLength(255)
                        ->unique(ignoreRecord: true),
                    TextInput::make('phone')
                        ->label('手机号')
                        ->tel()
                        ->required(fn (?User $record, Get $get): bool => $record !== null && blank($record->email) && blank($get('email')))
                        ->maxLength(20)
                        ->rule('regex:/^1[3-9]\d{9}$/')
                        ->unique(ignoreRecord: true),
                ]),
                Section::make('重置密码')->columns(['default' => 1, 'sm' => 2])->columnSpanFull()->schema([
                    TextInput::make('new_password')
                        ->label('重置登录密码')
                        ->password()
                        ->revealable()
                        ->nullable()
                        ->dehydrated(fn (?string $state): bool => filled($state))
                        ->rule(Password::default())
                        ->rule(new \App\Rules\PasswordByteLimit)
                        ->confirmed()
                        ->validationMessages([
                            'min' => '新密码至少需要 8 个字符。',
                        ])
                        ->helperText('留空表示不修改密码；新密码至少 8 个字符，并需再次确认。重置后该用户的现有登录会话将失效。'),
                    TextInput::make('new_password_confirmation')
                        ->label('确认新密码')
                        ->password()
                        ->revealable()
                        ->nullable(),
                ]),
                Section::make('用户头像')->columns(['default' => 1, 'sm' => 2])->columnSpanFull()->schema([
                    self::avatarUpload(),
                ]),
                Section::make('封禁资料')->columns(['default' => 1, 'sm' => 2])->columnSpanFull()->schema([
                    DateTimePicker::make('banned_until')
                        ->label('封禁到期')
                        ->seconds(false),
                    Textarea::make('ban_reason')
                        ->label('封禁原因')
                        ->rows(3)
                        ->columnSpanFull(),
                ]),
                Section::make('内部记录')->columns(['default' => 1, 'sm' => 2])->columnSpanFull()->schema([
                    Textarea::make('moderation_note')
                        ->label('内部备注')
                        ->rows(3)
                        ->columnSpanFull(),
                ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->extraAttributes(['class' => 'admin-content-table'])
            ->columns([
                ImageColumn::make('avatar')
                    ->label('头像')
                    ->state(fn (User $record): ?string => filled($record->avatar) ? url($record->avatar) : null)
                    ->circular(),
                TextColumn::make('name')->extraCellAttributes(['class' => 'admin-object-cell'])->wrap()
                    ->label('昵称')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')->extraCellAttributes(['class' => 'admin-object-cell'])->wrap()
                    ->label('邮箱')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('phone')
                    ->label('手机号')
                    ->searchable()
                    ->sortable()
                    ->placeholder('未填写'),
                TextColumn::make('registration_channel')->label('注册来源')->placeholder('历史未记录')
                    ->formatStateUsing(fn (?string $state): string => match ($state) { 'mini' => '小程序', 'web' => '网站', default => '历史未记录' })
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('mini_binding_status')->label('微信关联')->state(function (User $record): string {
                    if (! \Illuminate\Support\Facades\Schema::hasTable('wechat_mini_bindings')) return '尚未启用';
                    return \Illuminate\Support\Facades\DB::table('wechat_mini_bindings')->where('user_id', $record->id)
                        ->where('appid', config('services.wechat_mini.app_id'))->exists() ? '已关联' : '未关联';
                })->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('phone_verified_at')->label('手机号验证时间')->dateTime()->placeholder('未验证')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('role')
                    ->label('角色')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => [
                        'user' => '普通用户',
                        'submitter' => '投稿者',
                        'editor' => '编辑员',
                        'admin' => '管理员',
                    ][$state] ?? '未知')
                    ->sortable(),
                TextColumn::make('contributorProfile.display_name')
                    ->label('档案共建者')
                    ->placeholder('未授予')
                    ->badge(),
                TextColumn::make('contributorProfile.is_public')
                    ->label('公开展示')
                    ->badge()
                    ->formatStateUsing(fn (?bool $state, User $record): string => ! $record->contributorProfile
                        ? '未授予'
                        : ($state ? '公开' : '不公开')),                TextColumn::make('status')
                    ->label('状态')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => User::STATUSES[$state] ?? '正常')
                    ->sortable(),
                TextColumn::make('banned_until')
                    ->label('封禁到期')
                    ->dateTime('Y-m-d H:i')
                    ->placeholder('未封禁')
                    ->sortable(),
                TextColumn::make('last_login_at')
                    ->label('最近登录')
                    ->dateTime('Y-m-d H:i')
                    ->placeholder('从未登录')
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('注册时间')
                    ->dateTime('Y-m-d H:i')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('registration_channel')->label('注册来源')->options(['mini'=>'小程序','web'=>'网站','unknown'=>'历史未记录'])->visible(fn () => \Illuminate\Support\Facades\Schema::hasColumn('users', 'registration_channel'))->query(function ($query, array $data) { if (! \Illuminate\Support\Facades\Schema::hasColumn('users', 'registration_channel')) return $query; $value=$data['value'] ?? null; if ($value === 'unknown') $query->whereNull('registration_channel'); elseif (in_array($value, ['mini','web','web_admin'], true)) $query->where('registration_channel', $value); return $query; }),
                SelectFilter::make('status')
                    ->label('状态')
                    ->options(User::STATUSES),
                SelectFilter::make('role')
                    ->label('角色')
                    ->options(AdminUserManagementService::ROLES),
            ])
            ->defaultSort('created_at', 'desc')
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('enableSelected')
                        ->label('批量启用')
                        ->color('success')
                        ->requiresConfirmation()
                        ->action(function (Collection $records, AdminUserManagementService $service): void {
                            $operator = auth()->user();
                            abort_unless($operator instanceof User, 403);
                            $count = $records->filter(fn (User $record): bool => ! $record->is($operator) && $service->enable($record, $operator))->count();
                            Notification::make()->title('已启用 '.$count.' 个用户')->success()->send();
                        }),
                    BulkAction::make('disableSelected')
                        ->label('批量停用')
                        ->color('warning')
                        ->requiresConfirmation()
                        ->action(function (Collection $records, AdminUserManagementService $service): void {
                            $operator = auth()->user();
                            abort_unless($operator instanceof User, 403);
                            $count = $records->filter(fn (User $record): bool => ! $record->is($operator) && $service->disable($record, $operator))->count();
                            Notification::make()->title('已停用 '.$count.' 个用户')->success()->send();
                        }),
                    BulkAction::make('banSelected')
                        ->label('批量封禁')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->action(function (Collection $records, AdminUserManagementService $service): void {
                            $operator = auth()->user();
                            abort_unless($operator instanceof User, 403);
                            $count = $records->filter(fn (User $record): bool => ! $record->is($operator) && $service->ban($record, $operator))->count();
                            Notification::make()->title('已封禁 '.$count.' 个用户')->success()->send();
                        }),
                    BulkAction::make('unbanSelected')
                        ->label('批量解封')
                        ->color('success')
                        ->requiresConfirmation()
                        ->action(function (Collection $records, AdminUserManagementService $service): void {
                            $operator = auth()->user();
                            abort_unless($operator instanceof User, 403);
                            $count = $records->filter(fn (User $record): bool => ! $record->is($operator) && $service->unban($record, $operator))->count();
                            Notification::make()->title('已解封 '.$count.' 个用户')->success()->send();
                        }),
                ]),
            ])
            ->recordActions([
                Action::make('submissionQualification')->label('投稿资格记录')
                    ->url(fn (User $record) => '/admin/submission-applications?search='.urlencode($record->email ?? $record->name)),
                EditAction::make()->modalWidth('5xl')->stickyModalHeader()->stickyModalFooter()
                    ->using(function (User $record, array $data, AdminUserManagementService $service): User {
                        $operator = auth()->user();
                        abort_unless($operator instanceof User, 403);

                        $newPassword = $data['new_password'] ?? null;
                        $version = isset($data['profile_version']) ? (int) $data['profile_version'] : null;
                        unset($data['new_password'], $data['new_password_confirmation'], $data['profile_version']);

                        try {
                            $record = $service->updateProfile($record, $operator, $data, $version);
                        } catch (\Illuminate\Validation\ValidationException $error) {
                            if (isset($error->errors()['profile_version'])) {
                                Notification::make()->danger()->title('资料已更新，当前修改未保存')->body('请关闭后重新打开编辑窗口，再核对最新资料。')->send();
                            }
                            throw $error;
                        }

                        if (filled($newPassword)) {
                            $service->resetPassword($record, $operator, $newPassword);

                            Notification::make()
                                ->success()
                                ->title('用户资料和登录密码已更新')
                                ->body('该用户的现有登录会话已失效。')
                                ->send();
                        }

                        return $record;
                    }),
                Action::make('changeRole')->modalWidth('3xl')->stickyModalHeader()->stickyModalFooter()
                    ->label('调整角色')
                    ->color('warning')
                    ->visible(fn (User $record): bool => ! $record->is(auth()->user()))
                    ->requiresConfirmation()
                    ->form([
                        Select::make('role')
                            ->label('角色')
                            ->options(AdminUserManagementService::ROLES)
                            ->required(),
                    ])
                    ->fillForm(fn (User $record): array => ['role' => $record->role])
                    ->action(function (User $record, array $data, AdminUserManagementService $service): void {
                        $operator = auth()->user();
                        abort_unless($operator instanceof User, 403);
                        $service->changeRole($record, $operator, $data['role']);
                        Notification::make()->title('用户角色已更新')->success()->send();
                    }),
                Action::make('enable')
                    ->label('启用')
                    ->color('success')
                    ->visible(fn (User $record): bool => $record->status === 'disabled')
                    ->action(function (User $record, AdminUserManagementService $service): void {
                        $operator = auth()->user();
                        abort_unless($operator instanceof User, 403);
                        $service->enable($record, $operator);
                        Notification::make()->title('用户已启用')->success()->send();
                    }),
                Action::make('disable')->modalWidth('3xl')->stickyModalHeader()->stickyModalFooter()
                    ->label('停用')
                    ->color('warning')
                    ->visible(fn (User $record): bool => $record->status === 'active' && $record->role !== 'admin')
                    ->requiresConfirmation()
                    ->action(function (User $record, AdminUserManagementService $service): void {
                        $operator = auth()->user();
                        abort_unless($operator instanceof User, 403);
                        $service->disable($record, $operator);
                        Notification::make()->title('用户已停用')->success()->send();
                    }),

                Action::make('revokeSessions')->modalWidth('3xl')->stickyModalHeader()->stickyModalFooter()
                    ->label('强制退出全部会话')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->action(function (User $record, AdminUserManagementService $service): void {
                        $operator = auth()->user();
                        abort_unless($operator instanceof User, 403);
                        $service->revokeSessions($record, $operator);
                        Notification::make()->title('该用户的全部会话已失效')->success()->send();
                    }),

                Action::make('grantContributor')->modalWidth('4xl')->stickyModalHeader()->stickyModalFooter()
                    ->label('授予档案共建者')
                    ->color('primary')
                    ->visible(fn (User $record): bool => $record->role !== 'admin' && ! $record->contributorProfile?->isActive())
                    ->requiresConfirmation()
                    ->form([
                        TextInput::make('display_name')
                            ->label('展示名称')
                            ->required()
                            ->maxLength(255),
                        Textarea::make('bio')
                            ->label('公开简介')
                            ->rows(3)
                            ->maxLength(1000),
                        TextInput::make('contribution_focus')
                            ->label('贡献方向')
                            ->maxLength(255),
                        TextInput::make('sort_order')
                            ->label('展示顺序')
                            ->numeric()
                            ->minValue(0)
                            ->default(0),
                        Toggle::make('is_public')
                            ->label('公开展示')
                            ->default(false),
                    ])
                    ->fillForm(fn (User $record): array => [
                        'display_name' => $record->name,
                        'bio' => null,
                        'contribution_focus' => null,
                        'sort_order' => 0,
                        'is_public' => false,
                    ])
                    ->action(function (User $record, array $data): void {
                        $operator = auth()->user();
                        abort_unless($operator instanceof User, 403);

                        app(ContributorService::class)->grant($record, $operator, $data);

                        Notification::make()
                            ->success()
                            ->title('档案共建者已授予')
                            ->body('该用户已获得图片档案整理权限。')
                            ->send();
                    }),
                Action::make('editContributor')->modalWidth('4xl')->stickyModalHeader()->stickyModalFooter()
                    ->label('编辑共建者资料')
                    ->color('warning')
                    ->visible(fn (User $record): bool => $record->contributorProfile?->isActive() === true)
                    ->form([
                        TextInput::make('display_name')
                            ->label('展示名称')
                            ->required()
                            ->maxLength(255),
                        Textarea::make('bio')
                            ->label('公开简介')
                            ->rows(3)
                            ->maxLength(1000),
                        TextInput::make('contribution_focus')
                            ->label('贡献方向')
                            ->maxLength(255),
                        TextInput::make('sort_order')
                            ->label('展示顺序')
                            ->numeric()
                            ->minValue(0)
                            ->default(0),
                        Toggle::make('is_public')
                            ->label('公开展示'),
                    ])
                    ->fillForm(fn (User $record): array => [
                        'display_name' => $record->contributorProfile?->display_name ?: $record->name,
                        'bio' => $record->contributorProfile?->bio,
                        'contribution_focus' => $record->contributorProfile?->contribution_focus,
                        'sort_order' => $record->contributorProfile?->sort_order ?? 0,
                        'is_public' => (bool) ($record->contributorProfile?->is_public),
                    ])
                    ->action(function (User $record, array $data): void {
                        $operator = auth()->user();
                        abort_unless($operator instanceof User, 403);

                        app(ContributorService::class)->updateProfile($record, $operator, $data);

                        Notification::make()
                            ->success()
                            ->title('共建者资料已保存')
                            ->send();
                    }),
                Action::make('revokeContributor')->modalWidth('3xl')->stickyModalHeader()->stickyModalFooter()
                    ->label('撤销共建者')
                    ->color('danger')
                    ->visible(fn (User $record): bool => $record->role !== 'admin' && $record->contributorProfile?->isActive() === true)
                    ->requiresConfirmation()
                    ->action(function (User $record): void {
                        $operator = auth()->user();
                        abort_unless($operator instanceof User, 403);

                        app(ContributorService::class)->revoke($record, $operator);

                        Notification::make()
                            ->success()
                            ->title('档案共建者已撤销')
                            ->body('该用户的共建者资料已停用，若编辑员身份由本次授予产生，也已恢复为普通用户。')
                            ->send();
                    }),
                Action::make('ban')->modalWidth('3xl')->stickyModalHeader()->stickyModalFooter()
                    ->label('封禁')
                    ->color('danger')
                    ->visible(fn (User $record): bool => ! $record->isBanned())
                    ->form([
                        DateTimePicker::make('banned_until')
                            ->label('封禁到期')
                            ->seconds(false),
                        Textarea::make('ban_reason')
                            ->label('封禁原因')
                            ->rows(3),
                        Textarea::make('moderation_note')
                            ->label('内部备注')
                            ->rows(3),
                    ])
                    ->action(function (User $record, array $data, AdminUserManagementService $service): bool {
                        $operator = auth()->user();
                        abort_unless($operator instanceof User, 403);
                        return $service->ban($record, $operator, $data['ban_reason'] ?? null, $data['moderation_note'] ?? null, $data['banned_until'] ?? null);
                    }),
                Action::make('unban')->modalWidth('3xl')->stickyModalHeader()->stickyModalFooter()
                    ->label('解封')
                    ->color('success')
                    ->visible(fn (User $record): bool => $record->isBanned())
                    ->form([
                        Textarea::make('moderation_note')
                            ->label('内部备注')
                            ->rows(3),
                    ])
                    ->action(function (User $record, array $data, AdminUserManagementService $service): bool {
                        $operator = auth()->user();
                        abort_unless($operator instanceof User, 403);
                        return $service->unban($record, $operator, $data['moderation_note'] ?? null);
                    }),
            ]);
    }

    private static function avatarUpload(): FileUpload
    {
        return FileUpload::make('avatar_url')
            ->label('头像')
            ->image()
            ->disk('public')
            ->visibility('public')
            ->directory('avatars')
            ->maxSize(2048)
            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
            ->fetchFileInformation(false)
            ->saveUploadedFileUsing(function (BaseFileUpload $component, TemporaryUploadedFile $file): ?string {
                $extension = strtolower($file->getClientOriginalExtension() ?: 'jpg');
                $filename = Str::uuid().'.'.$extension;
                $path = app(\App\Services\PhotoStorage::class)->diskForKey()->putFileAs(
                    $component->getDirectory(),
                    $file,
                    $filename,
                    ['visibility' => 'public'],
                );

                return is_string($path) ? $path : null;
            })
            ->getUploadedFileUsing(function (BaseFileUpload $component, string $file, string|array|null $storedFileNames): ?array {
                $storage = app(\App\Services\PhotoStorage::class);
                $disk = $storage->diskForKey($file);

                try {
                    if (! $disk->exists($file)) {
                        return null;
                    }

                    $name = is_array($storedFileNames) ? ($storedFileNames[$file] ?? null) : $storedFileNames;

                    return [
                        'name' => $name ?? basename($file),
                        'size' => (int) $disk->size($file),
                        'type' => $disk->mimeType($file),
                        'url' => Str::sanitizeUrl($storage->url($file)),
                    ];
                } catch (Throwable) {
                    return null;
                }
            })
            ->deleteUploadedFileUsing(function (string|TemporaryUploadedFile $file): void {
                if ($file instanceof TemporaryUploadedFile) {
                    return;
                }

                // 移除按钮只更新草稿；成功保存后再删除旧头像，避免取消或版本冲突时丢图。
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageUsers::route('/'),
        ];
    }
}
