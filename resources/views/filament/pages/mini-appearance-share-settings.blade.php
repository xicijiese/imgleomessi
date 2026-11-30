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
            <h2 class="mini-settings-preview-title">{{ $previewLabel }}</h2>
            <p class="mini-settings-note">跟随左侧正在编辑的素材。也可点击各素材区的“预览此素材”切换。</p>
            <label class="mini-settings-field">预览方式<select class="mini-settings-input" wire:model.live="previewMode"><option value="material">当前素材效果</option><option value="actual">实际分享结果</option></select></label>
            @if($previewMode === 'actual' && str_starts_with($previewPath, 'defaults.') && $previewType !== 'home')
                <label class="mini-settings-field">用于核对分享规则的公开内容<select class="mini-settings-input" wire:model.live="previewKey"><option value="">请选择</option>@foreach($this->targetChoices($previewType) as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label>
            @endif
            <p class="mini-settings-note">{{ $previewMode === 'material' ? '这里只展示左侧指定的标题、封面及裁切，不使用内容自身封面覆盖。' : '按实际分享优先级生成；内容自身的封面可优先于备用封面。' }}</p>
            <x-filament::button wire:click="refreshPreview" wire:loading.attr="disabled" color="gray">刷新草稿素材预览</x-filament::button>
            @if($previewError)<p role="alert">{{ $previewError }}</p>@endif
            @if($preview)
                <article style="background:#fff;color:#25241f;border:1px solid #ddd;border-radius:12px;overflow:hidden">
                    <h3 style="padding:16px">{{ $preview['title'] }}</h3>
                    @if($preview['image_url'])<img src="{{ $preview['image_url'] }}" alt="好友卡片封面" style="width:100%;aspect-ratio:5/4;object-fit:cover;object-position:{{ $preview['x'] }}% {{ $preview['y'] }}%">@else<div class="mini-settings-empty">当前素材未指定封面，实际分享将按规则自动选择。</div>@endif
                    <p style="padding:12px;font-size:12px">小程序 · 球王影像</p>
                </article>
            @else
                <div class="mini-settings-empty">在左侧选择素材或修改字段，右侧会跟随显示。</div>
            @endif
            <p class="mini-settings-note">外观默认值不改变微信卡片外壳。此处只校对标题、封面与裁切；微信实际卡片由微信决定，最终统一验收。M17海报继续使用已确认固定模板，不提供图片保存功能。</p>
        </aside>
    </div>
    @include('filament.partials.mini-config-history', ['scopes' => ['sharing']])
</x-filament-panels::page>
