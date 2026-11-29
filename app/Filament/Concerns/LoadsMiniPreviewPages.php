<?php

namespace App\Filament\Concerns;

use App\Services\MiniListSettings;
use App\Services\MiniRecommendationSettings;
use Illuminate\Http\Request;
use Livewire\Attributes\Locked;

trait LoadsMiniPreviewPages
{
    public ?string $previewMoreError = null;
    #[Locked]
    public string $previewFingerprint = '';
    #[Locked]
    public string $previewLoadedKey = '';
    #[Locked]
    public ?string $previewLoadedSlug = null;
    #[Locked]
    public int $previewOtherVersion = 0;

    protected function rememberPreview(): void
    {
        $this->previewMoreError = null;
        $this->previewLoadedKey = $this->previewKey;
        $this->previewLoadedSlug = $this->previewData['album']['slug'] ?? $this->previewData['topic']['slug'] ?? null;
        $this->previewFingerprint = hash('sha256', json_encode($this->form->getState(), JSON_THROW_ON_ERROR));
        $this->previewOtherVersion = (int) ($this->previewData[static::PREVIEW_SCOPE === 'lists' ? 'recommendation_version' : 'config_version'] ?? (static::PREVIEW_SCOPE === 'lists' ? app(MiniRecommendationSettings::class)->published()['version'] : app(MiniListSettings::class)->published()['version']));
    }

    public function loadPreviewMore(): void
    {
        abort_unless(static::canAccess(), 403);
        $collection = match ($this->previewKey) { 'gallery', 'album' => 'photos', 'topics' => 'topics', 'albums', 'topic' => 'albums', default => null };
        abort_unless($collection, 422);
        if (! $this->previewData || ! ($this->previewData[$collection]['has_more'] ?? false)) return;
        $this->previewMoreError = null;
        // 编辑后必须从首批重新预览，不能混用不同数量、排序或置顶的页边界。
        $config = $this->form->getState();
        $other = static::PREVIEW_SCOPE === 'lists' ? app(MiniRecommendationSettings::class)->published() : app(MiniListSettings::class)->published();
        if ($this->previewLoadedKey !== $this->previewKey || $this->previewFingerprint !== hash('sha256', json_encode($config, JSON_THROW_ON_ERROR)) || $other['version'] !== $this->previewOtherVersion) {
            $this->refreshPreview();
            return;
        }
        $own = static::PREVIEW_SCOPE === 'lists' ? app(MiniListSettings::class)->preview($config) : app(MiniRecommendationSettings::class)->preview($config);
        $lists = static::PREVIEW_SCOPE === 'lists' ? $own : $other;
        $recommendations = static::PREVIEW_SCOPE === 'lists' ? $other : $own;
        $request = Request::create('/mini-preview', 'GET', ['page' => $this->previewData[$collection]['next_page']]);
        try {
            $next = match ($this->previewKey) {
                'gallery' => app(\App\Services\MiniGallery::class)->payload($request, $lists, $recommendations),
                'albums' => app(\App\Services\MiniAlbums::class)->payload($request, $lists, $recommendations),
                'topics' => app(\App\Services\MiniTopics::class)->payload($request, $lists, $recommendations),
                'album' => app(\App\Services\MiniAlbumDetail::class)->payload($request, $this->previewLoadedSlug, $lists),
                'topic' => app(\App\Services\MiniTopicDetail::class)->payload($request, $this->previewLoadedSlug, $lists),
            };
            $id = $collection === 'photos' ? 'id' : 'slug';
            $next[$collection]['data'] = collect(array_merge($this->previewData[$collection]['data'], $next[$collection]['data']))->unique($id)->values()->all();
            $this->previewData = $next;
        } catch (\Throwable $error) {
            report($error);
            $this->previewMoreError = '更多内容暂时未能加载，已展示内容保留，请重试。';
        }
    }
}
