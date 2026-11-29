<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\LoadsMiniPreviewPages;

use App\Models\Album;
use App\Services\MiniListSettings as ListConfig;
use App\Services\MiniHomepage;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Http\Request;
use Livewire\Attributes\Locked;
use UnitEnum;

class MiniListSettings extends Page
{
    use LoadsMiniPreviewPages;

    protected const PREVIEW_SCOPE = 'lists';
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;
    protected static string|UnitEnum|null $navigationGroup = '小程序管理';
    protected static ?string $navigationLabel = '列表配置';
    protected static ?string $title = '小程序列表配置';
    protected string $view = 'filament.pages.mini-list-settings';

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
        Notification::make()->title('小程序列表配置已发布')->success()->send();
    }

    public function restorePrevious(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->fillState(app(ListConfig::class)->restorePrevious(auth()->user(), $this->revision, $this->publishedVersion));
        Notification::make()->title('上一发布版已载入草稿，检查并发布后才生效')->success()->send();
    }

    public function resetSuggestion(): void
    {
        abort_unless(static::canAccess(), 403);
        abort_unless(isset(ListConfig::PAGES[$this->previewKey]), 422);
        $config = $this->form->getRawState();
        $config[$this->previewKey] = app(ListConfig::class)->defaults()[$this->previewKey];
        $this->form->fill($config);
        $this->refreshPreview();
    }

    public function updatedPreviewKey(): void { $this->refreshPreview(); }

    public function refreshPreview(): void
    {
        abort_unless(static::canAccess(), 403);
        abort_unless(isset(ListConfig::PAGES[$this->previewKey]), 422);
        $snapshot = app(ListConfig::class)->preview($this->form->getState());
        $request = Request::create('/mini-preview');
        $this->previewMessage = null;
        $this->previewMoreError = null;
        $slug = $this->previewKey === 'album'
            ? Album::published()->whereHas('photos', fn ($query) => $query->whereIn('photos.id', app(MiniHomepage::class)->publicPhotos()->select('photos.id')))->orderBy('id')->value('slug')
            : array_key_first(app(MiniHomepage::class)->topics());
        if (in_array($this->previewKey, ['album', 'topic'], true) && ! $slug) {
            $this->previewData = null;
            $this->previewMessage = '暂无可预览的公开内容，发布配置不会创建内容。';
            return;
        }
        $this->previewData = match ($this->previewKey) {
            'gallery' => app(\App\Services\MiniGallery::class)->payload($request, $snapshot),
            'albums' => app(\App\Services\MiniAlbums::class)->payload($request, $snapshot),
            'topics' => app(\App\Services\MiniTopics::class)->payload($request, $snapshot),
            'album' => app(\App\Services\MiniAlbumDetail::class)->payload($request, $slug, $snapshot),
            'topic' => app(\App\Services\MiniTopicDetail::class)->payload($request, $slug, $snapshot),
        };
        $this->rememberPreview();
    }

    public function form(Schema $schema): Schema
    {
        $tabs = [];
        foreach (ListConfig::PAGES as $key => [$title, $initial, $max]) {
            $fields = [TextInput::make($key.'.per_page')->label('每次加载数量')->numeric()->required()->minValue(1)->maxValue($max)->rules(['integer'])
                ->helperText('允许1—'.$max.'项；建议初值'.$initial.'。加载数量与每行列数无关。')];
            if (in_array($key, ['gallery', 'albums'], true)) {
                $fields[] = Select::make($key.'.sort')->label('首次进入时的默认排序')->options($key === 'gallery' ? ListConfig::GALLERY_SORTS : ListConfig::ALBUM_SORTS)->required()
                    ->helperText('用户主动选择排序后，继续使用用户的选择。');
            }
            $tabs[] = Tab::make($title)->schema($fields);
        }

        return $schema->components([Tabs::make('列表配置')->tabs($tabs)])->statePath('data');
    }
}
