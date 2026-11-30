<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\LoadsMiniPhotoChoices;
use App\Services\MiniAdminPhotoChoices;

use App\Filament\Concerns\LoadsMiniPreviewPages;

use App\Services\MiniRecommendationSettings as ListConfig;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Http\Request;
use Livewire\Attributes\Locked;
use UnitEnum;

class MiniRecommendationSettings extends Page
{
    use LoadsMiniPreviewPages;
    use LoadsMiniPhotoChoices;

    protected const PREVIEW_SCOPE = 'recommendations';
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;
    protected static string|UnitEnum|null $navigationGroup = '小程序管理';
    protected static ?string $navigationLabel = '分类与推荐';
    protected static ?string $title = '小程序分类与推荐';
    protected string $view = 'filament.pages.mini-recommendation-settings';

    public ?array $data = [];
    #[Locked]
    public int $revision = 0;
    #[Locked]
    public int $publishedVersion = 0;
    public string $previewKey = 'gallery';
    public string $previewTheme = 'dark';
    public ?array $previewData = null;
    public ?string $previewMessage = null;

    public static function canAccess(): bool { return auth()->user()?->isAdministrator() ?? false; }

    public function mount(): void { $this->reloadDraft(); }

    private function fillState(array $state): void
    {
        $this->revision = $state['revision'];
        $this->publishedVersion = $state['published_version'];
        $this->form->fill($state['config']);
        $this->refreshPreview();
    }

    public function reloadDraft(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->fillState(app(ListConfig::class)->state());
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->fillState(app(ListConfig::class)->save(auth()->user(), $this->form->getState(), $this->revision));
        Notification::make()->title('草稿已保存，公开列表未改变')->success()->send();
    }

    public function publish(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->fillState(app(ListConfig::class)->publish(auth()->user(), $this->form->getState(), $this->revision, $this->publishedVersion));
        Notification::make()->title('小程序分类与推荐已发布')->success()->send();
    }

    public function restorePrevious(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->fillState(app(ListConfig::class)->restorePrevious(auth()->user(), $this->revision, $this->publishedVersion));
        Notification::make()->title('上一发布版已载入草稿，检查并发布后才生效')->success()->send();
    }

    public function updatedPreviewKey(): void { $this->refreshPreview(); }

    public function refreshPreview(): void
    {
        abort_unless(static::canAccess(), 403);
        abort_unless(isset(['gallery' => true, 'albums' => true, 'topics' => true][$this->previewKey]), 422);
        $snapshot = app(ListConfig::class)->preview($this->form->getState());
        $request = Request::create('/mini-preview');
        $this->previewMessage = null;
        $this->previewMoreError = null;
        $this->previewData = match ($this->previewKey) {
            'gallery' => app(\App\Services\MiniGallery::class)->payload($request, null, $snapshot),
            'albums' => app(\App\Services\MiniAlbums::class)->payload($request, null, $snapshot),
            'topics' => app(\App\Services\MiniTopics::class)->payload($request, null, $snapshot),
        };
        $this->rememberPreview();
    }

    public function form(Schema $schema): Schema
    {
        $tabs = [Tab::make('可用分类')->schema([Repeater::make('categories')->label('完整主分类：启停与顺序')->addable(false)->deletable(false)->reorderableWithButtons()->table([TableColumn::make('主分类'), TableColumn::make('启用')])->helperText('默认启用前五项；八个既有主分类均可按需启用，发布后同步到小程序筛选。')->schema([
            Select::make('slug')->label('主分类')->options(\App\Models\Category::ROOT_CATEGORIES)->disabled()->dehydrated()->required(),
            Toggle::make('enabled')->label('在小程序中启用'),
        ])])];
        foreach (['gallery' => '图库置顶', 'albums' => '相册置顶', 'topics' => '专题置顶'] as $key => $title) {
            $fields = [Select::make('id')->label('公开内容')->searchable()->required()
                ->options(fn () => app(ListConfig::class)->choices($key))
                ->getSearchResultsUsing(fn (string $search) => app(ListConfig::class)->choices($key, $search))
                ->getOptionLabelUsing(fn ($value) => $value ? app(ListConfig::class)->label($key, (string) $value) ?? '已失效，请移除' : null)];
            if ($key === 'gallery') $fields[0] = MiniAdminPhotoChoices::field(Select::make('id')->label('公开图片')->required());
            if ($key !== 'gallery') {
                $fields[] = TextInput::make('x')->label('封面横向焦点（0—100%）')->numeric()->rules(['integer'])->minValue(0)->maxValue(100)->default(50)->required();
                $fields[] = TextInput::make('y')->label('封面纵向焦点（0—100%）')->numeric()->rules(['integer'])->minValue(0)->maxValue(100)->default(50)->required();
            }
            $tabs[] = Tab::make($title)->schema([Repeater::make($key)->label($title.'（从上到下）')->table($key === 'gallery' ? [TableColumn::make('公开内容')] : [TableColumn::make('公开内容')->width('60%'), TableColumn::make('横向焦点（%）')->width('16%'), TableColumn::make('纵向焦点（%）')->width('16%')])->schema($fields)->defaultItems(0)->maxItems($key === 'gallery' ? 40 : ($key === 'albums' ? 24 : 12))->reorderableWithButtons()
                ->helperText('只选择公开可用内容，不重复；发布时按A02实际加载数量检查上限。筛选后只有匹配内容优先，不改变WEB顺序。')]);
        }
        return $schema->components([Tabs::make('分类与推荐')->tabs($tabs)])->statePath('data');
    }
}
