<x-filament-panels::page class="mini-settings-page">
    <p>仅配置小程序列表。数量与每行列数无关；不改变网站分页、首页数量、评论每批10条或详情内的内容顺序。</p>
    <div class="mini-settings-actions">
        <x-filament::button wire:click="save" wire:loading.attr="disabled">保存草稿</x-filament::button>
        <x-filament::button wire:click="restorePrevious" color="gray" wire:confirm="将上一发布版本载入草稿？不会立即改变公开列表。" wire:loading.attr="disabled">上一版载入草稿</x-filament::button>
        <x-filament::button wire:click="publish" wire:confirm="确认发布这五项列表配置？仅影响小程序新请求，网站不变。" wire:loading.attr="disabled">检查并发布</x-filament::button>
        <x-filament::button wire:click="reloadDraft" color="gray" wire:confirm="重新加载会放弃尚未保存的修改。">重新加载</x-filament::button>
    </div>
    <p>草稿版本 {{ $revision }} · 发布版本 {{ $publishedVersion }} · 配置范围：仅小程序</p>
    @if($errors->any())
        <div role="alert"><p>尚未保存或发布，请检查：</p><ul>@foreach(array_unique($errors->all()) as $message)<li>{{ $message }}</li>@endforeach</ul></div>
    @endif
    <div class="mini-list-editor mini-settings-layout">
        <section>{{ $this->form }}<p class="mini-list-note">专题列表沿用后台专题顺序，相册详情沿用图片顺序，专题详情沿用关联相册顺序。置顶、可用分类及手机封面焦点由“分类与推荐”配置管理，不在此重复设置。</p></section>
        <aside class="mini-settings-preview"><h2 class="mini-settings-preview-title">列表草稿预览</h2>
            <label for="mini-list-preview-key">选择预览页面</label>
            <select id="mini-list-preview-key" wire:model.live="previewKey" class="mini-list-select">@foreach(\App\Services\MiniListSettings::PAGES as $key => $definition)<option value="{{ $key }}">{{ $definition[0] }}</option>@endforeach</select>
            <div class="mini-settings-actions" style="margin:12px 0">
                <x-filament::button wire:click="refreshPreview" color="gray">更新草稿预览</x-filament::button>
                <x-filament::button wire:click="$set('previewTheme', '{{ $previewTheme === 'dark' ? 'light' : 'dark' }}')" color="gray">预览{{ $previewTheme === 'dark' ? '浅色' : '深色' }}</x-filament::button>
                <x-filament::button wire:click="resetSuggestion" color="gray">恢复当前预览页建议值到草稿</x-filament::button>
            </div>
            <p class="mini-list-note">真实公开内容的草稿预览，可继续加载；编辑配置后重新预览，预览不发布，不修改原内容，不代替微信页面交互验收。</p>
            @include('filament.partials.mini-list-preview')
        </aside>
    </div>

    @include('filament.partials.mini-config-history', ['scopes' => ['lists']])
</x-filament-panels::page>
