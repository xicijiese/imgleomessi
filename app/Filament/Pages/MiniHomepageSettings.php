<?php

namespace App\Filament\Pages;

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
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Illuminate\Validation\ValidationException;
use UnitEnum;

class MiniHomepageSettings extends Page
{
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
        $this->form->fill($state['config']);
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
                $messages[implode('.', $parts)] = $errors;
            }
            throw ValidationException::withMessages($messages);
        }
    }

    public function refreshPreview(): void
    {
        abort_unless(static::canAccess(), 403);
        // 预览只接受表单字段，经DTO筛选；不提供匿名草稿预览接口。
        $this->previewData = app(MiniHomepage::class)->payload(preview: $this->form->getState());
    }

    public function form(Schema $schema): Schema
    {
        $enabled = fn () => Toggle::make('enabled')->label('启用')->default(true);
        $target = fn () => Select::make('target')->label('点击去向')->options(MiniHomeSettings::TARGETS)->live()
            ->afterStateUpdated(fn (Set $set) => $set('resource', null));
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
                Select::make('photo_id')->label('图库展示图（与专用运营图二选一）')->searchable()
                    ->options(fn () => app(MiniHomepage::class)->publicPhotos()->orderByDesc('id')->limit(100)->pluck('title', 'id')->all())
                    ->getSearchResultsUsing(fn (string $search) => app(MiniHomepage::class)->publicPhotos()->where('title', 'like', '%'.$search.'%')->limit(30)->pluck('title', 'id')->all())
                    ->getOptionLabelUsing(fn ($value) => app(MiniHomepage::class)->publicPhotos()->whereKey($value)->value('title')),
                FileUpload::make('image_key')->label('专用运营图（使用时清空图库展示图）')
                    ->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(5120)
                    ->disk('public')->fetchFileInformation(false)
                    ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file) => app(MiniBannerMedia::class)->upload(auth()->user(), $file))
                    ->getUploadedFileUsing(function (string $file): ?array {
                        $url = app(MiniBannerMedia::class)->url($file);
                        return $url ? ['name' => basename($file), 'size' => 0, 'type' => 'image/webp', 'url' => url($url)] : null;
                    })
                    ->helperText('JPG、PNG、WebP，最大5MB、4096×4096像素；转为最长边2048像素的展示图。移除仅取消引用，保留历史版本文件。'),
                TextInput::make('x')->label('手机封面横向焦点（%）')->integer()->minValue(0)->maxValue(100)->default(50),
                TextInput::make('y')->label('手机封面纵向焦点（%）')->integer()->minValue(0)->maxValue(100)->default(50),
                TextInput::make('start')->label('开始展示（北京时间）')->type('datetime-local')->afterStateHydrated(fn (TextInput $component, ?string $state) => $component->state(str_replace(' ', 'T', $state ?? ''))),
                TextInput::make('end')->label('结束展示（北京时间）')->type('datetime-local')->afterStateHydrated(fn (TextInput $component, ?string $state) => $component->state(str_replace(' ', 'T', $state ?? ''))),
                TextInput::make('title')->label('辅助名称')->maxLength(30), $target()->placeholder('不跳转'), $resource(), $enabled(),
            ])->reorderable()->defaultItems(0)]),
            Tab::make('快捷入口')->schema([Repeater::make('shortcuts')->label('首页四个圆形入口')->maxItems(12)->schema([
                TextInput::make('title')->label('名称')->maxLength(30), $target(), $resource(), $enabled(),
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
            Tab::make('照片菜单')->schema([TextInput::make('display.photos')->label('首页每批照片数')->integer()->minValue(1)->maxValue(24)->required()->default(8), Repeater::make('menus')->label('最新照片分类菜单')->maxItems(8)->schema([
                TextInput::make('title')->label('菜单名称')->maxLength(30),
                Select::make('category_id')->label('公开分类（留空表示全部）')->searchable()->options(fn () => Category::query()->where('visibility', 'public')->with('parent')->orderBy('sort_order')->get()->filter(fn ($category) => ! $category->parent || $category->parent->visibility === 'public')->mapWithKeys(fn ($category) => [$category->id => ($category->parent ? $category->parent->name.' / ' : '').$category->name])->all()),
                $enabled(),
            ])->reorderable()->defaultItems(0)]),
        ])])->statePath('data');
    }
}
