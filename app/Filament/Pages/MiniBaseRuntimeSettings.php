<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Services\MiniAgreements;
use BackedEnum;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema as DatabaseSchema;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Symfony\Component\HttpKernel\Exception\HttpException;
use UnitEnum;

class MiniBaseRuntimeSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = '小程序管理';

    protected static ?string $navigationLabel = '基础与运行';

    protected static ?string $title = '小程序基础与运行';

    protected string $view = 'filament.pages.mini-base-runtime-settings';

    public ?array $data = [];

    #[Locked]
    public array $drafts = [];

    #[Locked]
    public bool $ready = false;

    #[Locked]
    public array $history = [];

    public string $previewType = 'terms';
    public array $info = [];
    #[Locked]
    public int $infoRevision = 0;
    #[Locked]
    public int $infoVersion = 0;
    public array $runtime = [];
    #[Locked] public int $runtimeRevision = 0;
    #[Locked] public int $runtimeVersion = 0;

    public function reloadRuntime(): void
    {
        abort_unless(static::canAccess(), 403);
        $state = app(\App\Services\MiniRuntimeSettings::class)->state();
        $this->runtime = $state['config']; $this->runtimeRevision = $state['revision']; $this->runtimeVersion = $state['version'];
    }

    public function saveRuntime(bool $publish = false): void
    {
        abort_unless(static::canAccess(), 403);
        app(\App\Services\MiniRuntimeSettings::class)->write(auth()->user(), $this->runtime, $this->runtimeRevision, $publish ? $this->runtimeVersion : null);
        $this->reloadRuntime();
        Notification::make()->success()->title($publish ? '小程序运行设置已发布' : '运行草稿已保存')->send();
    }

    public function restoreRuntime(): void
    {
        abort_unless(static::canAccess(), 403);
        app(\App\Services\MiniRuntimeSettings::class)->restore(auth()->user(), $this->runtimeRevision, $this->runtimeVersion);
        $this->reloadRuntime();
        Notification::make()->success()->title('上一版已载入草稿，检查并发布后生效')->send();
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->isAdministrator() ?? false;
    }

    public function mount(): void
    {
        $this->reloadDrafts();
        if ($this->ready) { $this->reloadInfo(); if (DatabaseSchema::hasTable('mini_config_states')) $this->reloadRuntime(); }
    }

    public function reloadInfo(): void
    {
        abort_unless(static::canAccess(), 403);
        if (! DatabaseSchema::hasTable('mini_config_states')) return;
        $state = app(\App\Services\MiniSiteInfo::class)->state();
        $this->info = $state['config']; $this->infoRevision = $state['revision']; $this->infoVersion = $state['version'];
    }

    public function saveInfo(bool $publish = false): void
    {
        abort_unless(static::canAccess(), 403);
        app(\App\Services\MiniSiteInfo::class)->write(auth()->user(), $this->info, $this->infoRevision, $publish ? $this->infoVersion : null);
        $this->reloadInfo();
        Notification::make()->success()->title($publish ? '小程序说明已发布' : '说明草稿已保存，公开内容未改变')->send();
    }

    public function restoreInfo(): void
    {
        abort_unless(static::canAccess(), 403);
        app(\App\Services\MiniSiteInfo::class)->restore(auth()->user(), $this->infoRevision, $this->infoVersion);
        $this->reloadInfo();
        Notification::make()->success()->title('上一说明版已载入草稿，检查并发布后生效')->send();
    }

    private function checkReady(): bool
    {
        abort_unless(static::canAccess(), 403);
        $this->ready = DatabaseSchema::hasTable('mini_agreement_versions') && DatabaseSchema::hasColumn('mini_agreement_versions', 'draft_revision')
            && DatabaseSchema::hasColumn('mini_agreement_versions', 'effective_on');

        return $this->ready;
    }

    public function reloadDrafts(): void
    {
        if (! $this->checkReady()) {
            return;
        }
        $data = [];
        $this->drafts = [];
        foreach (['terms', 'privacy'] as $type) {
            $draft = DB::table('mini_agreement_versions')->where('channel', 'mini')->where('type', $type)->whereNull('published_at')->orderByDesc('id')->first();
            $published = DB::table('mini_agreement_versions')->where('channel', 'mini')->where('type', $type)->whereNotNull('published_at')->orderByDesc('published_at')->orderByDesc('id')->first();
            $this->drafts[$type] = ['id' => $draft?->id, 'hash' => $draft?->content_sha256, 'revision' => $draft?->draft_revision ?? 0];
            $data[$type] = ['version' => $draft?->version ?? '', 'content' => $draft?->content ?? $published?->content ?? '',
                'effective_on' => $draft?->effective_on, 'reviewed' => false];
        }
        $this->form->fill($data);
        $this->history = DB::table('mini_agreement_versions')->where('channel', 'mini')->whereNotNull('published_at')->orderByDesc('published_at')->orderByDesc('id')
            ->limit(10)->get(['id', 'type', 'version', 'effective_on', 'published_at'])->map(fn ($row) => (array) $row)->all();
    }

    public function startNewVersions(): void
    {
        $this->reloadDrafts();
        if (! $this->ready) {
            return;
        }
        foreach (['terms', 'privacy'] as $type) {
            $this->drafts[$type] = ['id' => null, 'hash' => null, 'revision' => 0];
            $this->data[$type]['version'] = '';
            $this->data[$type]['reviewed'] = false;
        }
        $this->form->fill($this->data);
    }

    public function save(): void
    {
        if (! $this->checkReady()) {
            return;
        }
        $this->persist(false);
        $this->reloadDrafts();
        Notification::make()->title('协议草稿已保存，公开文本未改变')->success()->send();
    }

    public function publish(): void
    {
        if (! $this->checkReady()) {
            return;
        }
        $this->persist(true);
        $this->reloadDrafts();
        Notification::make()->title('两份小程序协议已发布，历史记录保留')->success()->send();
    }

    private function persist(bool $publish): void
    {
        $data = $this->form->getState();
        if ($publish) {
            foreach (['terms', 'privacy'] as $type) {
                if (! ($data[$type]['reviewed'] ?? false)) {
                    throw ValidationException::withMessages(['data.'.$type.'.reviewed' => '请人工核对这份完整文本后再发布。']);
                }
            }
        }
        try {
            DB::transaction(function () use ($data, $publish): void {
                /** @var User $actor */ $actor = auth()->user();
                $service = app(MiniAgreements::class);
                $ids = [];
                foreach (['terms', 'privacy'] as $type) {
                    $state = $this->drafts[$type];
                    $ids[] = $service->saveDraft($actor, ['type' => $type, 'version' => $data[$type]['version'], 'content' => $data[$type]['content'],
                        'effective_on' => $data[$type]['effective_on'] ?: null], $state['id'], $state['hash'], $state['revision']);
                }
                if ($publish) {
                    $review = DB::table('mini_agreement_versions')->whereIn('id', $ids)->orderBy('id')->get()->map(fn ($row) => [
                        'id' => $row->id, 'sha256' => $row->content_sha256, 'revision' => $row->draft_revision,
                    ])->all();
                    $service->publishPair($actor, $review, true);
                }
            });
        } catch (HttpException $error) {
            if (! in_array($error->getStatusCode(), [409, 503], true)) {
                throw $error;
            }
            throw ValidationException::withMessages(['data.terms.version' => $error->getMessage()]);
        }
    }

    public function form(Schema $schema): Schema
    {
        $tabs = [];
        foreach (['terms' => '用户协议', 'privacy' => '隐私政策'] as $type => $title) {
            $reset = fn (Set $set) => $set($type.'.reviewed', false);
            $tabs[] = Tab::make($title)->columns(2)->schema([
                TextInput::make($type.'.version')->label('新版本号')->required()->maxLength(32)->live(onBlur: true)->afterStateUpdated($reset),
                DatePicker::make($type.'.effective_on')->label('生效日期（北京时间）')->native()->live()->afterStateUpdated($reset)
                    ->helperText('草稿可暂不填；发布时必须已到生效日期，不自动定时发布。'),
                Textarea::make($type.'.content')->columnSpanFull()->label('正式全文（待人工核定）')->required()->rows(16)->maxLength(200000)->live(onBlur: true)->afterStateUpdated($reset),
                Checkbox::make($type.'.reviewed')->columnSpanFull()->label('已人工核对运营主体、信息用途、保存期限和权利受理；勾选不代表系统合规认证'),
            ]);
        }

        return $schema->components([Tabs::make('协议与隐私')->tabs($tabs)])->statePath('data');
    }
}
