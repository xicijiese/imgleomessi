<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\LoadsMiniPhotoChoices;
use App\Services\MiniAdminPhotoChoices;

use App\Models\Category;
use App\Services\MiniHomepage;
use App\Services\MiniHomeSettings;
use App\Services\MiniBannerMedia;
use BackedEnum;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Illuminate\Validation\ValidationException;
use UnitEnum;
use Illuminate\Support\HtmlString;

class MiniHomepageSettings extends Page
{
    use LoadsMiniPhotoChoices;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDevicePhoneMobile;

    protected static string|UnitEnum|null $navigationGroup = '小程序管理';

    protected static ?string $navigationLabel = '首页配置';

    protected static ?string $title = '小程序首页配置';

    protected string $view = 'filament.pages.mini-homepage-settings';

    public ?array $data = [];

    #[Locked]
    public int $revision = 0;

    #[Locked]
    public int $publishedVersion = 0;

    public string $previewTheme = 'dark';

    public ?array $previewData = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->isAdministrator() ?? false;
    }

    public function mount(): void
    {
        $this->reloadDraft();
    }

    public function reloadDraft(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->fillState(app(MiniHomeSettings::class)->state());
    }

    private function fillState(array $state): void
    {
        $this->revision = $state['revision'];
        $this->publishedVersion = $state['published_version'];
        // 旧的空分类“全部”占位已由系统固定菜单接管，不改其他已有菜单。
        $config = $state['config'];
        $config['menus'] = array_values(array_filter($config['menus'], fn ($row) => ! empty($row['category_id'])));
        $this->form->fill($config);
        $this->refreshPreview();
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);
        $config = $this->form->getState();
        $this->fillState($this->withFieldErrors(fn () => app(MiniHomeSettings::class)->save(auth()->user(), $config, $this->revision)));
        Notification::make()->title('草稿已保存，公开页面未改变')->success()->send();
    }

    public function publish(): void
    {
        abort_unless(static::canAccess(), 403);
        $config = $this->form->getState();
        $this->fillState($this->withFieldErrors(fn () => app(MiniHomeSettings::class)->publish(auth()->user(), $config, $this->revision, $this->publishedVersion)));
        Notification::make()->title('小程序首页已发布')->success()->send();
    }

    public function restorePrevious(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->fillState(app(MiniHomeSettings::class)->restorePrevious(auth()->user(), $this->revision, $this->publishedVersion));
        Notification::make()->title('上一版已载入草稿，检查并发布后生效')->success()->send();
    }

    private function withFieldErrors(callable $action): array
    {
        try {
            return $action();
        } catch (ValidationException $error) {
            $messages = [];
            foreach ($error->errors() as $path => $errors) {
                $parts = explode('.', preg_replace('/^config\./', 'data.', $path));
                if (($parts[0] ?? '') === 'data' && isset($parts[2]) && ctype_digit($parts[2])) {
                    // Repeater在页面保留UUID键，服务校验使用顺序下标；错误仍应回到原字段。
                    $parts[2] = (string) (array_keys($this->data[$parts[1]] ?? [])[(int) $parts[2]] ?? $parts[2]);
                }
                if (($parts[3] ?? '') === 'social_items' && isset($parts[4]) && ctype_digit($parts[4])) {
                    $parts[4] = (string) (array_keys($this->data[$parts[1]][$parts[2]]['social_items'] ?? [])[(int) $parts[4]] ?? $parts[4]);
                }
                $messages[implode('.', $parts)] = $errors;
            }
            throw ValidationException::withMessages($messages);
        }
    }

    public function refreshPreview(): void
    {
        abort_unless(static::canAccess(), 403);
        // 预览只接受表单字段，经DTO筛选；不提供匿名草稿预览接口。
        $config = $this->form->getState(shouldCallHooksBefore: false);
        $previewMedia = [];
        foreach (['banners' => 'image_key', 'shortcuts' => 'icon_key'] as $section => $field) {
            foreach ($config[$section] ?? [] as $index => $row) {
                $file = $row[$field] ?? null;
                if ($file instanceof TemporaryUploadedFile) {
                    $key = 'preview:'.$file->getFilename();
                    $previewMedia[$key] = $file->temporaryUrl();
                    $config[$section][$index][$field] = $key;
                } elseif (is_string($file) && filled($file)) {
                    $previewMedia[$file] = app(MiniBannerMedia::class)->previewUrl($file);
                }
            }
        }
        foreach ($config['shortcuts'] ?? [] as $index => $row) {
            foreach ($row['social_items'] ?? [] as $itemIndex => $item) {
                $file = $item['icon_key'] ?? null;
                if ($file instanceof TemporaryUploadedFile) {
                    $key = 'preview:'.$file->getFilename();
                    $previewMedia[$key] = $file->temporaryUrl();
                    $config['shortcuts'][$index]['social_items'][$itemIndex]['icon_key'] = $key;
                } elseif (is_string($file) && filled($file)) {
                    $previewMedia[$file] = app(MiniBannerMedia::class)->previewUrl($file);
                }
            }
        }
        $this->previewData = app(MiniHomepage::class)->payload(preview: $config, previewMedia: $previewMedia);
    }

    private function uploadMedia(TemporaryUploadedFile $file, FileUpload $component, bool $icon): string
    {
        try {
            return $icon ? app(MiniBannerMedia::class)->uploadIcon(auth()->user(), $file) : app(MiniBannerMedia::class)->upload(auth()->user(), $file);
        } catch (ValidationException $error) {
            throw ValidationException::withMessages([$component->getStatePath() => collect($error->errors())->flatten()->all()]);
        }
    }

    private function bannerLabel(array $state): HtmlString
    {
        $photo = ! empty($state['photo_id']) ? app(MiniHomepage::class)->publicPhotos()->find($state['photo_id']) : null;
        $url = ! empty($state['image_key']) ? app(MiniBannerMedia::class)->url($state['image_key']) : ($photo ? \App\Services\PublicMediaUrl::thumbnail($photo) : null);
        $image = $url ? '<img src="'.e(url($url)).'" alt="" loading="lazy">' : '';
        return new HtmlString('<span class="mini-photo-option">'.$image.'<span>'.e(($state['title'] ?? '') ?: ($photo?->title ?: '轮播图')).'</span><small>'.(($state['enabled'] ?? true) ? '已启用' : '未启用').'</small></span>');
    }

    public function form(Schema $schema): Schema
    {
        $enabled = fn () => Toggle::make('enabled')->label('启用')->default(true);
        $target = fn (bool $shortcut = false) => Select::make('target')->label('点击去向')->options($shortcut ? MiniHomeSettings::SHORTCUT_TARGETS : MiniHomeSettings::TARGETS)->live()
            ->afterStateUpdated(function (Set $set, Get $get) use ($shortcut): void {
                $set('resource', null); $set('external_url', null);
                if ($shortcut && $get('target') === 'SOCIAL') {
                    if ($get('social_title') === null && empty($get('social_items'))) {
                        $set('social_title', '社交媒体');
                        $set('social_items', MiniHomeSettings::SOCIAL_ITEMS);
                    }
                    $this->refreshPreview();
                }
            });
        $external = fn () => TextInput::make('external_url')->label('外部网页地址')->maxLength(2048)
            ->visible(fn (Get $get) => $get('target') === 'WEB')->required(fn (Get $get) => $get('target') === 'WEB')
            ->helperText('仅支持HTTPS网页；正式打开前须在微信后台配置对应业务域名。');
        $resource = fn () => Select::make('resource')->label('关联图片或专题')->searchable()
            ->visible(fn (Get $get) => in_array($get('target'), ['M06', 'M08'], true))
            ->options(fn (Get $get) => $get('target') === 'M08'
                ? collect(app(MiniHomepage::class)->topics())->pluck('title', 'slug')->all()
                : app(MiniHomepage::class)->publicPhotos()->orderByDesc('id')->limit(100)->pluck('title', 'uuid')->all())
            ->getSearchResultsUsing(fn (string $search, Get $get) => $get('target') === 'M08'
                ? collect(app(MiniHomepage::class)->topics())->filter(fn ($topic) => mb_stripos($topic['title'], trim($search)) !== false)->take(30)->pluck('title', 'slug')->all()
                : app(MiniHomepage::class)->publicPhotos()->where('title', 'like', '%'.$search.'%')->limit(30)->pluck('title', 'uuid')->all())
            ->getOptionLabelUsing(fn ($value, Get $get) => $get('target') === 'M08'
                ? app(MiniHomepage::class)->topic((string) $value)['title'] ?? null
                : app(MiniHomepage::class)->publicPhotos()->where('uuid', $value)->value('title'));

        return $schema->components([Tabs::make('首页配置')->tabs([
            Tab::make('轮播图')->schema([Toggle::make('display.autoplay')->label('自动播放')->default(true), TextInput::make('display.interval')->label('轮播间隔（毫秒，2000—15000）')->integer()->minValue(2000)->maxValue(15000)->required()->default(5000), Repeater::make('banners')->label('图片轮播')->maxItems(5)->schema([
                MiniAdminPhotoChoices::field(Select::make('photo_id')->label('图库展示图（与专用运营图二选一）'), 'id'),
                FileUpload::make('image_key')->label('专用运营图（使用时清空图库展示图）')
                    ->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(5120)
                    ->disk('public')->fetchFileInformation(false)
                    ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file, FileUpload $component) => $this->uploadMedia($file, $component, false))
                    ->getUploadedFileUsing(function (string $file): ?array {
                        $url = app(MiniBannerMedia::class)->previewUrl($file);
                        return $url ? ['name' => basename($file), 'size' => 0, 'type' => 'image/webp', 'url' => $url] : null;
                    })
                    ->helperText('JPG、PNG、WebP，最大5MB、4096×4096像素；转为最长边2048像素的展示图。移除仅取消引用，保留历史版本文件。'),
                TextInput::make('x')->label('手机封面横向焦点（%）')->integer()->minValue(0)->maxValue(100)->default(50),
                TextInput::make('y')->label('手机封面纵向焦点（%）')->integer()->minValue(0)->maxValue(100)->default(50),
                TextInput::make('start')->label('开始展示（北京时间）')->type('datetime-local')->afterStateHydrated(fn (TextInput $component, ?string $state) => $component->state(str_replace(' ', 'T', $state ?? ''))),
                TextInput::make('end')->label('结束展示（北京时间）')->type('datetime-local')->afterStateHydrated(fn (TextInput $component, ?string $state) => $component->state(str_replace(' ', 'T', $state ?? ''))),
                TextInput::make('title')->label('辅助名称')->maxLength(30), $target()->placeholder('不跳转'), $resource(), $external(), $enabled(),
            ])->collapsible()->itemLabel(fn (array $state): HtmlString => $this->bannerLabel($state))->reorderable()->reorderableWithButtons()->defaultItems(0)]),
            Tab::make('快捷入口')->schema([Repeater::make('shortcuts')->label('首页快捷入口（可启用1—12个）')->maxItems(12)->schema([
                FileUpload::make('icon_key')->label('自定义圆形图标（可选）')
                    ->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(5120)
                    ->validationMessages(['image' => '请选择有效图片。', 'mimetypes' => '仅支持JPG、PNG和WebP图片。', 'max' => '图标不能超过5MB。'])
                    ->disk('public')->fetchFileInformation(false)
                    ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file, FileUpload $component) => $this->uploadMedia($file, $component, true))
                    ->getUploadedFileUsing(function (string $file): ?array {
                        $url = app(MiniBannerMedia::class)->previewUrl($file);
                        return $url ? ['name' => basename($file), 'size' => 0, 'type' => 'image/webp', 'url' => $url] : null;
                    })
                    ->helperText('JPG、PNG、WebP，最大5MB、4096×4096像素；居中裁成512×512，铺满整个圆圈。建议使用主体铺满的正方形图片；移除恢复默认图标，历史文件保留。'),
                TextInput::make('title')->label('名称')->maxLength(30), $target(true), $resource(), $external(),
                Group::make()->schema([
                    TextInput::make('social_title')->label('弹窗标题')->maxLength(30)->default('社交媒体')->live(debounce: 500)
                        ->afterStateUpdated(fn () => $this->refreshPreview())
                        ->validationMessages(['max' => '弹窗标题不能超过30个字符。']),
                    Repeater::make('social_items')->label('社交媒体账号')->maxItems(20)->schema([
                        TextInput::make('platform')->label('平台名称')->maxLength(30)->live(debounce: 500)
                            ->validationMessages(['max' => '平台名称不能超过30个字符。']),
                        TextInput::make('account')->label('账号名或网址')->maxLength(160)->live(debounce: 500)
                            ->validationMessages(['max' => '账号名或网址不能超过160个字符。']),
                        FileUpload::make('icon_key')->label('平台图标 / 网站Logo（可选）')
                            ->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(5120)
                            ->validationMessages(['image' => '请选择有效图片。', 'mimetypes' => '仅支持JPG、PNG和WebP图片。', 'max' => '图标不能超过5MB。'])
                            ->disk('public')->fetchFileInformation(false)
                            ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file, FileUpload $component) => $this->uploadMedia($file, $component, true))
                            ->getUploadedFileUsing(function (string $file): ?array {
                                $url = app(MiniBannerMedia::class)->previewUrl($file);
                                return $url ? ['name' => basename($file), 'size' => 0, 'type' => 'image/webp', 'url' => $url] : null;
                            })->helperText('JPG、PNG、WebP，最大5MB，4096×4096像素；居中裁成正方形。移除不删除历史文件。'),
                        $enabled()->live(),
                    ])->afterStateUpdated(fn () => $this->refreshPreview())->reorderable()->reorderableWithButtons()->addActionLabel('添加社交媒体')->default(MiniHomeSettings::SOCIAL_ITEMS),
                ])->visible(fn (Get $get) => $get('target') === 'SOCIAL')->dehydratedWhenHidden(),
                $enabled(),
            ])->reorderable()->defaultItems(0)]),
            Tab::make('公告管理')->schema([Repeater::make('notices')->label('首页公告')->maxItems(20)->schema([
                TextInput::make('title')->label('标题')->maxLength(100), Textarea::make('body')->label('正文')->rows(4)->maxLength(5000),
                TextInput::make('start')->label('开始时间（北京时间）')->type('datetime-local')
                    ->afterStateHydrated(fn (TextInput $component, ?string $state) => $component->state(str_replace(' ', 'T', $state ?? ''))),
                TextInput::make('end')->label('结束时间（北京时间）')->type('datetime-local')
                    ->afterStateHydrated(fn (TextInput $component, ?string $state) => $component->state(str_replace(' ', 'T', $state ?? ''))),
                $enabled(),
            ])->reorderable()->defaultItems(0)]),
            Tab::make('热门专题')->schema([TextInput::make('display.topics')->label('首页最多展示专题数')->integer()->minValue(1)->maxValue(12)->required()->default(4), Repeater::make('topics')->label('选择并排序已有专题')->maxItems(12)->schema([
                Select::make('slug')->label('专题')->searchable()->options(fn () => collect(app(MiniHomepage::class)->topics())->pluck('title', 'slug')->all()), $enabled(),
            ])->reorderable()->defaultItems(0)]),
            Tab::make('照片菜单')->schema([TextInput::make('display.photos')->label('首页每批照片数')->integer()->minValue(1)->maxValue(24)->required()->default(8), Repeater::make('menus')->label('自定义照片分类菜单（全部由系统固定保留）')->maxItems(8)->schema([
                TextInput::make('title')->label('菜单名称')->maxLength(30),
                Select::make('category_id')->label('公开分类')->placeholder('请选择具体子分类')->required()->searchable()->optionsLimit(5000)
                    ->options(fn () => app(MiniHomepage::class)->menuCategoryChoices())
                    ->getOptionLabelUsing(fn ($value) => app(MiniHomepage::class)->menuCategoryLabel((int) $value))
                    ->helperText('按主类分组、组内按后台顺序排列；全部固定在最右侧，默认展示全部最新照片，无需另建空名称菜单。'),
                $enabled(),
            ])->reorderable()->defaultItems(0)]),
        ])])->statePath('data');
    }
}
