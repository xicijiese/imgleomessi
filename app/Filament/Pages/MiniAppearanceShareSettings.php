<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\LoadsMiniPhotoChoices;
use App\Services\MiniAdminPhotoChoices;

use App\Services\MiniShareSettings;
use App\Services\MiniShares;
use App\Services\MiniHomepage;
use App\Services\PublicMediaUrl;
use Filament\Actions\Action;
use BackedEnum;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Locked;
use UnitEnum;

class MiniAppearanceShareSettings extends Page
{
    use LoadsMiniPhotoChoices;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPaintBrush;
    protected static string|UnitEnum|null $navigationGroup = '小程序管理';
    protected static ?string $navigationLabel = '外观与分享';
    protected static ?string $title = '小程序外观与分享';
    protected string $view = 'filament.pages.mini-appearance-share-settings';
    public ?array $data = [];
    #[Locked] public int $revision = 0;
    #[Locked] public int $version = 0;
    public string $previewType = 'home';
    public string $previewKey = 'home';
    public ?array $preview = null;
    public string $previewError = '';
    #[Locked] public string $previewPath = 'defaults.home';
    public string $previewMode = 'material';
    public string $previewLabel = '首页 M01 · 默认素材';

    public static function canAccess(): bool { return auth()->user()?->isAdministrator() ?? false; }
    public function mount(): void { $this->reloadDraft(); }

    public function reloadDraft(): void
    {
        abort_unless(static::canAccess(), 403);
        $state = app(MiniShareSettings::class)->state();
        $selected = str_starts_with($this->previewPath, 'overrides.') ? data_get($this->data, $this->previewPath) : null;
        $this->revision = $state['revision']; $this->version = $state['version']; $this->form->fill($state['config']);
        if (str_starts_with($this->previewPath, 'overrides.')) {
            $this->previewPath = 'defaults.home';
            foreach ($this->data['overrides'] ?? [] as $key => $item) {
                if ($selected && ($item['type'] ?? null) === ($selected['type'] ?? null) && ($item['key'] ?? null) === ($selected['key'] ?? null)) {
                    $this->previewPath = 'overrides.'.$key;
                    break;
                }
            }
        }
        $this->refreshPreview();
    }

    public function save(bool $publish = false): void
    {
        abort_unless(static::canAccess(), 403);
        app(MiniShareSettings::class)->write(auth()->user(), $this->form->getState(), $this->revision, $publish ? $this->version : null);
        $this->reloadDraft();
        Notification::make()->title($publish ? '小程序外观与分享已发布' : '草稿已保存，公开配置未改变')->success()->send();
    }

    public function restorePrevious(): void
    {
        abort_unless(static::canAccess(), 403);
        app(MiniShareSettings::class)->restore(auth()->user(), $this->revision, $this->version);
        $this->reloadDraft();
        Notification::make()->title('上一发布版已载入草稿，检查并发布后才生效')->success()->send();
    }

    public function followMaterial(string $path): void
    {
        abort_unless(static::canAccess(), 403);
        $path = preg_replace('/^data\./', '', $path);
        if (! preg_match('/^(defaults\.(home|photo|album|topic)|overrides\.[a-zA-Z0-9-]+)$/D', $path)) return;
        if ($this->previewPath !== $path) $this->previewMode = 'material';
        $this->previewPath = $path;
        $this->refreshPreview();
    }

    public function updatedPreviewMode(): void { $this->refreshPreview(); }
    public function updatedPreviewKey(): void { $this->refreshPreview(); }

    public function refreshPreview(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->preview = null; $this->previewError = '';
        $material = data_get($this->data, $this->previewPath);
        if (! is_array($material)) { $this->previewError = '请在左侧选择需要预览的素材。'; return; }
        $default = str_starts_with($this->previewPath, 'defaults.');
        $type = $default ? substr($this->previewPath, 9) : ($material['type'] ?? '');
        if (! isset(MiniShareSettings::TYPES[$type])) { $this->previewError = '请先在左侧选择目标类型。'; return; }
        if ($this->previewType !== $type) $this->previewKey = $type === 'home' ? 'home' : '';
        $this->previewType = $type;
        $this->previewLabel = MiniShareSettings::TYPES[$type].($default ? ' · 默认或备用素材' : ' · 专属素材');
        if (! $default) $this->previewKey = (string) ($material['key'] ?? '');
        if ($this->previewMode === 'material') {
            $photo = filled($material['cover'] ?? null) ? app(MiniHomepage::class)->publicPhotos()->where('uuid', $material['cover'])->first() : null;
            $image = $photo ? PublicMediaUrl::display($photo) : null;
            $this->preview = ['title' => (string) ($material['title'] ?? ''), 'image_url' => $image ? url($image) : null,
                'x' => max(0, min(100, (int) ($material['x'] ?? 50))), 'y' => max(0, min(100, (int) ($material['y'] ?? 50)))];
            return;
        }
        $data = app(MiniShareSettings::class)->validate($this->form->getState());
        try {
            $material = app(MiniShares::class)->material($type, $type === 'home' ? 'home' : $this->previewKey, $data);
            $this->preview = array_intersect_key($material, array_flip(['title', 'image_url', 'x', 'y']));
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface|\Illuminate\Database\Eloquent\ModelNotFoundException) {
            $this->previewError = '请选择公开内容核对实际分享效果；内容可能已下架或不存在。';
        }
    }

    private function fields(bool $required): array
    {
        $follow = function ($component): void {
            $this->followMaterial(substr($component->getStatePath(), 0, strrpos($component->getStatePath(), '.')));
        };
        return [TextInput::make('title')->columnSpanFull()->label('分享标题')->maxLength(80)->required($required)->validationMessages(['required' => '请填写分享标题。', 'max' => '分享标题最多80个字符。'])->live(onBlur: true)->afterStateUpdated($follow)
                ->helperText($required ? '默认或备用标题；是否采用取决于实际分享规则。' : '留空自动使用内容自身标题。'),
            MiniAdminPhotoChoices::field(Select::make('cover')->columnSpanFull()->label('公开封面素材'))->live()->afterStateUpdated($follow)
                ->placeholder('未指定；按分享规则自动选择'),
            TextInput::make('x')->label('封面横向焦点（%）')->integer()->minValue(0)->maxValue(100)->required()->default(50)->live(onBlur: true)->afterStateUpdated($follow),
            TextInput::make('y')->label('封面纵向焦点（%）')->integer()->minValue(0)->maxValue(100)->required()->default(50)->live(onBlur: true)->afterStateUpdated($follow)];
    }

    private function coverChoices(string $search): array
    {
        return app(\App\Services\MiniHomepage::class)->publicPhotos()->where('title', 'like', '%'.str_replace(['%', '_'], ['\\%', '\\_'], $search).'%')->latest('id')->limit(50)->pluck('title', 'uuid')->all();
    }

    public function form(Schema $schema): Schema
    {
        $defaults = [];
        foreach (MiniShareSettings::TYPES as $type => $label) $defaults[] = Section::make($label)->statePath($type)->columns(2)->headerActions([Action::make('preview'.$type)->label('预览此素材')->action(fn () => $this->followMaterial('defaults.'.$type))])->schema($this->fields(true));
        return $schema->components([Tabs::make('外观与分享')->tabs([
            Tab::make('默认外观')->schema([ToggleButtons::make('theme')->label('新设备默认外观')->options(['dark' => 'Bright Amber 深色', 'light' => 'Bright Amber 浅色'])->inline()->required()
                ->helperText('只用于尚未选择外观的设备，设备手动选择优先。不修改WEB或Filament外观。')]),
            Tab::make('默认与备用分享素材')->schema([Section::make('首页默认素材与其他内容的备用素材')->description('首页优先使用指定封面；图片、相册、专题优先使用自身内容，缺失时再使用备用素材。专属定制优先。')->statePath('defaults')->schema($defaults)]),
            Tab::make('内容专属定制（可选）')->schema([Repeater::make('overrides')->label('为具体内容选择特殊文案或封面')->maxItems(100)->defaultItems(0)->columns(2)->schema([
                Toggle::make('enabled')->label('启用专属定制')->default(true)->required(),
                Select::make('type')->label('目标类型')->options(MiniShareSettings::TYPES)->required()->live()->afterStateUpdated(function (Set $set, $component): void { $set('key', null); $this->followMaterial(substr($component->getStatePath(), 0, strrpos($component->getStatePath(), '.'))); }),
                Select::make('key')->label('具体公开内容')->searchable()->required()->options(fn (Get $get) => $this->targetChoices((string) $get('type')))
                    ->getSearchResultsUsing(fn (string $search, Get $get) => $this->targetChoices((string) $get('type'), $search))
                    ->live()->afterStateUpdated(function ($component): void { $this->followMaterial(substr($component->getStatePath(), 0, strrpos($component->getStatePath(), '.'))); })
                    ->getOptionLabelUsing(function ($value, Get $get) { try { return app(MiniShares::class)->target((string) $get('type'), (string) $value)['title']; } catch (\Throwable) { return '内容失效，请重新选择'; } }),
                ...$this->fields(false),
            ])->helperText('专属设置优先；留空字段按内容自身及默认/备用规则选择。这里只管理小程序分享，不改WEB内容。')]),
        ])])->statePath('data');
    }

    public function targetChoices(string $type, string $search = ''): array
    {
        return match ($type) {
            'home' => ['home' => '小程序首页'],
            'photo' => $this->coverChoices($search),
            'album', 'topic' => app(\App\Services\MiniRecommendationSettings::class)->choices($type === 'album' ? 'albums' : 'topics', $search),
            default => [],
        };
    }
}
