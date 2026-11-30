<x-filament-panels::page class="mini-settings-page">
    <div class="mini-settings-actions">
        <x-filament::button wire:click="save" wire:loading.attr="disabled">保存草稿</x-filament::button>
        <x-filament::button wire:click="restorePrevious" wire:loading.attr="disabled" color="gray" :disabled="$version < 2">恢复上一发布版</x-filament::button>
        <x-filament::button wire:click="save(true)" wire:loading.attr="disabled" color="warning">检查并发布</x-filament::button>
        <x-filament::button wire:click="reloadDraft" wire:loading.attr="disabled" color="gray">重新读取</x-filament::button>
    </div>
    <p>草稿修订 {{ $revision }} · 发布版 {{ $version ?: '尚未发布' }} · 配置范围：仅小程序</p>
    <div class="mini-settings-layout">
        <div class="mini-settings-form">{{ $this->form }}</div>
        <aside class="mini-settings-preview">
            <h2 class="mini-settings-preview-title">好友分享素材示意 · 非小程序页面</h2>
            <label class="mini-settings-field">预览类型<select class="mini-settings-input" wire:model.live="previewType"><option value="home">首页</option><option value="photo">图片</option><option value="album">相册</option><option value="topic">专题</option></select></label>
            <label class="mini-settings-field">具体公开内容<select class="mini-settings-input" wire:model="previewKey"><option value="">请选择</option>@foreach($this->targetChoices($previewType) as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label>
            <x-filament::button wire:click="refreshPreview" wire:loading.attr="disabled" color="gray">刷新草稿素材预览</x-filament::button>
            @if($previewError)<p role="alert">{{ $previewError }}</p>@endif
            @if($preview)
                <article style="background:#fff;color:#25241f;border:1px solid #ddd;border-radius:12px;overflow:hidden">
                    <h3 style="padding:16px">{{ $preview['title'] }}</h3>
                    @if($preview['image_url'])<img src="{{ $preview['image_url'] }}" alt="好友卡片封面" style="width:100%;aspect-ratio:5/4;object-fit:cover;object-position:{{ $preview['x'] }}% {{ $preview['y'] }}%">@endif
                    <p style="padding:12px;font-size:12px">小程序 · 球王影像</p>
                </article>
            @else
                <div class="mini-settings-empty">选择预览类型和公开内容后，点击“刷新草稿素材预览”，核对分享标题、封面与裁切。</div>
            @endif
            <p class="mini-settings-note">外观默认值不改变微信卡片外壳。此处只校对标题、封面与裁切；微信实际卡片由微信决定，最终统一验收。M17海报继续使用已确认固定模板，不提供图片保存功能。</p>
        </aside>
    </div>
    @include('filament.partials.mini-config-history', ['scopes' => ['sharing']])
</x-filament-panels::page>
