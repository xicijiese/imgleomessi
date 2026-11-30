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

    #[Locked]
    public array $published = [];

    #[Locked]
    public array $reviews = [];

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

    private function documentType(string $type): string
    {
        abort_unless(in_array($type, ['terms', 'privacy'], true), 404);

        return $type;
    }

    private function reviewFingerprint(array $data): string
    {
        return hash('sha256', json_encode([$data['version'], $data['content'], $data['effective_on'] ?? null], JSON_THROW_ON_ERROR));
    }

    public function reloadDrafts(?string $type = null): void
    {
        if ($type !== null) $this->documentType($type);
        if (! $this->checkReady()) return;
        foreach ($type === null ? ['terms', 'privacy'] : [$type] as $documentType) {
            $draft = DB::table('mini_agreement_versions')->where('channel', 'mini')->where('type', $documentType)->whereNull('published_at')->orderByDesc('id')->first();
            $published = DB::table('mini_agreement_versions')->where('channel', 'mini')->where('type', $documentType)->whereNotNull('published_at')->orderByDesc('published_at')->orderByDesc('id')->first();
            $this->published[$documentType] = $published ? ['version' => $published->version, 'effective_on' => $published->effective_on, 'published_at' => $published->published_at] : null;
            $this->drafts[$documentType] = ['id' => $draft?->id, 'hash' => $draft?->content_sha256, 'revision' => $draft?->draft_revision ?? 0,
                'published' => $draft === null && $published !== null];
            $row = $draft ?? $published;
            $data = ['version' => $row?->version ?? '', 'content' => $row?->content ?? '', 'effective_on' => $row?->effective_on];
            $data['reviewed'] = ($this->reviews[$documentType] ?? null) === $this->reviewFingerprint($data);
            $name = $documentType.'Form';
            $this->{$name}->fill($data);
            foreach (['version', 'content', 'effective_on', 'reviewed'] as $field) $this->resetValidation('data.'.$documentType.'.'.$field);
        }
        $this->history = DB::table('mini_agreement_versions')->where('channel', 'mini')->whereNotNull('published_at')->orderByDesc('published_at')->orderByDesc('id')
            ->limit(10)->get(['id', 'type', 'version', 'effective_on', 'published_at'])->map(fn ($row) => (array) $row)->all();
    }

    public function startNewVersion(string $type): void
    {
        $this->documentType($type);
        if (! $this->checkReady()) return;
        $this->reloadDrafts($type);
        if ($this->drafts[$type]['id'] !== null) {
            throw ValidationException::withMessages(['data.'.$type.'.version' => '已有未发布草稿，请先处理当前草稿。']);
        }
        $this->drafts[$type] = ['id' => null, 'hash' => null, 'revision' => 0, 'published' => false];
        unset($this->reviews[$type]);
        $this->data[$type]['version'] = '';
        $this->data[$type]['reviewed'] = false;
        $name = $type.'Form';
        $this->{$name}->fill($this->data[$type]);
    }

    public function save(string $type): void
    {
        $this->documentType($type);
        if (! $this->checkReady()) return;
        $this->persist($type, false);
        $this->reloadDrafts($type);
        Notification::make()->title(($type === 'terms' ? '用户协议' : '隐私政策').'草稿已保存，公开文本未改变')->success()->send();
    }

    public function publish(string $type): void
    {
        $this->documentType($type);
        if (! $this->checkReady()) return;
        $this->persist($type, true);
        $this->reloadDrafts($type);
        Notification::make()->title(($type === 'terms' ? '用户协议' : '隐私政策').'已发布，历史记录保留')->success()->send();
    }

    private function persist(string $type, bool $publish): void
    {
        $state = $this->drafts[$type];
        if ($state['published']) {
            throw ValidationException::withMessages(['data.'.$type.'.version' => '当前显示的是已发布版本；修改前请点击“另建版本草稿”。']);
        }
        $name = $type.'Form';
        $data = $this->{$name}->getState();
        if ($publish && ! ($data['reviewed'] ?? false)) {
            throw ValidationException::withMessages(['data.'.$type.'.reviewed' => '请人工核对这份完整文本后再发布。']);
        }
        try {
            DB::transaction(function () use ($type, $data, $state, $publish): void {
                $service = app(MiniAgreements::class);
                $id = $service->saveDraft(auth()->user(), ['type' => $type, 'version' => $data['version'], 'content' => $data['content'],
                    'effective_on' => $data['effective_on'] ?: null], $state['id'], $state['hash'], $state['revision']);
                if ($publish) {
                    $row = DB::table('mini_agreement_versions')->where('id', $id)->first();
                    $service->publishVersion(auth()->user(), $type, ['id' => $id, 'sha256' => $row->content_sha256, 'revision' => $row->draft_revision], true);
                }
            });
        } catch (ValidationException $error) {
            $messages = [];
            foreach ($error->errors() as $field => $errors) $messages['data.'.$type.'.'.$field] = $errors;
            throw ValidationException::withMessages($messages);
        } catch (HttpException $error) {
            if (! in_array($error->getStatusCode(), [409, 503], true)) throw $error;
            throw ValidationException::withMessages(['data.'.$type.'.version' => $error->getMessage()]);
        }
        if ($data['reviewed'] ?? false) $this->reviews[$type] = $this->reviewFingerprint($data);
        else unset($this->reviews[$type]);
    }

    public function termsForm(Schema $schema): Schema
    {
        return $this->agreementForm($schema, 'terms');
    }

    public function privacyForm(Schema $schema): Schema
    {
        return $this->agreementForm($schema, 'privacy');
    }

    private function agreementForm(Schema $schema, string $type): Schema
    {
        $reset = fn (Set $set) => $set('reviewed', false);

        return $schema->columns(2)->components([
            TextInput::make('version')->label(fn () => ($this->drafts[$type]['published'] ?? false) ? '已发布版本号' : '草稿版本号')->required()->maxLength(32)
                ->regex('/^[a-zA-Z0-9][a-zA-Z0-9._-]*$/')
                ->validationMessages(['required' => '请填写版本号。', 'max' => '版本号最多32个字符。',
                    'regex' => '版本号只能包含英文字母、数字、点、下划线和短横线，且须以字母或数字开头。'])
                ->live(onBlur: true)->afterStateUpdated($reset),
            DatePicker::make('effective_on')->label('生效日期（北京时间）')->native()->live()->afterStateUpdated($reset)
                ->validationMessages(['date' => '请填写有效的生效日期。', 'date_format' => '请填写有效的生效日期，格式为年-月-日。'])
                ->helperText('草稿可暂不填；发布时必须已到生效日期，不自动定时发布。'),
            Textarea::make('content')->columnSpanFull()->label('完整正文')->required()->rows(16)->maxLength(200000)
                ->notRegex('/\x00/')->validationMessages(['required' => '请填写完整正文。', 'max' => '正文最多200000个字符。', 'not_regex' => '正文包含无效字符，请移除后重试。'])
                ->live(onBlur: true)->afterStateUpdated($reset),
            Checkbox::make('reviewed')->columnSpanFull()->label('已人工核对运营主体、信息用途、保存期限和权利受理；勾选不代表系统合规认证'),
        ])->disabled(fn () => $this->drafts[$type]['published'] ?? false)->statePath('data.'.$type);
    }
}
