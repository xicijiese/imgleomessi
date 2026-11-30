<?php

namespace App\Filament\Pages;

use App\Services\MiniShareSettings;
use App\Services\MiniShares;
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

    public static function canAccess(): bool { return auth()->user()?->isAdministrator() ?? false; }
    public function mount(): void { $this->reloadDraft(); }

    public function reloadDraft(): void
    {
        abort_unless(static::canAccess(), 403);
        $state = app(MiniShareSettings::class)->state();
        $this->revision = $state['revision']; $this->version = $state['version']; $this->form->fill($state['config']);
    }

    public function save(bool $publish = false): void
    {
        abort_unless(static::canAccess(), 403);
        app(MiniShareSettings::class)->write(auth()->user(), $this->form->getState(), $this->revision, $publish ? $this->version : null);
        $this->reloadDraft(); $this->preview = null;
        Notification::make()->title($publish ? '小程序外观与分享已发布' : '草稿已保存，公开配置未改变')->success()->send();
    }

    public function restorePrevious(): void
    {
        abort_unless(static::canAccess(), 403);
        app(MiniShareSettings::class)->restore(auth()->user(), $this->revision, $this->version);
        $this->reloadDraft(); $this->preview = null;
        Notification::make()->title('上一发布版已载入草稿，检查并发布后才生效')->success()->send();
    }

    public function refreshPreview(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->preview = null; $this->previewError = '';
        $data = app(MiniShareSettings::class)->validate($this->form->getState());
        try { $material = app(MiniShares::class)->material($this->previewType, $this->previewKey, $data);
            $this->preview = array_intersect_key($material, array_flip(['title', 'image_url', 'x', 'y'])); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface|\Illuminate\Database\Eloquent\ModelNotFoundException) { $this->previewError = '内容未选择、已下架或不存在，请重新选择公开目标。'; }
    }

    private function fields(bool $required): array
    {
        return [TextInput::make('title')->columnSpanFull()->label('分享标题')->maxLength(80)->required($required)->helperText($required ? '仅当专属定制及内容自身都无标题时兜底。' : '留空自动使用内容标题，内容也无标题时使用通用兜底。'),
            Select::make('cover')->columnSpanFull()->label('公开封面素材')->searchable()->options(fn () => $this->coverChoices(''))
                ->getSearchResultsUsing(fn (string $search) => $this->coverChoices($search))
                ->getOptionLabelUsing(fn ($value) => app(\App\Services\MiniHomepage::class)->publicPhotos()->where('uuid', $value)->value('title') ?? '封面失效，请重新选择')
                ->placeholder('自动使用内容封面')->helperText('仅使用公开图片展示图。自动素材不读取原图，不接受外部URL。'),
            TextInput::make('x')->label('好友卡片封面横向焦点（%）')->integer()->minValue(0)->maxValue(100)->required()->default(50),
            TextInput::make('y')->label('好友卡片封面纵向焦点（%）')->integer()->minValue(0)->maxValue(100)->required()->default(50)];
    }

    private function coverChoices(string $search): array
    {
        return app(\App\Services\MiniHomepage::class)->publicPhotos()->where('title', 'like', '%'.str_replace(['%', '_'], ['\\%', '\\_'], $search).'%')->latest('id')->limit(50)->pluck('title', 'uuid')->all();
    }

    public function form(Schema $schema): Schema
    {
        $defaults = [];
        foreach (MiniShareSettings::TYPES as $type => $label) $defaults[] = Section::make($label)->statePath($type)->columns(2)->schema($this->fields(true));
        return $schema->components([Tabs::make('外观与分享')->tabs([
            Tab::make('默认外观')->schema([ToggleButtons::make('theme')->label('新设备默认外观')->options(['dark' => 'Bright Amber 深色', 'light' => 'Bright Amber 浅色'])->inline()->required()
                ->helperText('只用于尚未选择外观的设备，设备手动选择优先。不修改WEB或Filament外观。')]),
            Tab::make('通用兜底素材')->schema([Section::make('正常内容自动使用自身标题与封面')->description('仅在专属定制与内容自身均无可用值时兜底，无需逐条手填。')->statePath('defaults')->schema($defaults)]),
            Tab::make('内容专属定制（可选）')->schema([Repeater::make('overrides')->label('为具体内容选择特殊文案或封面')->maxItems(100)->defaultItems(0)->columns(2)->schema([
                Toggle::make('enabled')->label('启用专属定制')->default(true)->required(),
                Select::make('type')->label('目标类型')->options(MiniShareSettings::TYPES)->required()->live()->afterStateUpdated(fn (Set $set) => $set('key', null)),
                Select::make('key')->label('具体公开内容')->searchable()->required()->options(fn (Get $get) => $this->targetChoices((string) $get('type')))
                    ->getSearchResultsUsing(fn (string $search, Get $get) => $this->targetChoices((string) $get('type'), $search))
                    ->getOptionLabelUsing(function ($value, Get $get) { try { return app(MiniShares::class)->target((string) $get('type'), (string) $value)['title']; } catch (\Throwable) { return '内容失效，请重新选择'; } }),
                ...$this->fields(false),
            ])->helperText('标题与封面分别回退：专属定制→内容自身→通用兜底。这里只管理好友卡片素材，不改列表封面或WEB内容。')]),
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
