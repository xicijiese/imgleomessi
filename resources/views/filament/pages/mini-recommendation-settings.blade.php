<x-filament-panels::page class="mini-settings-page">
    <p>设置小程序筛选入口、列表置顶与封面裁切；不改变网站分类、置顶、封面焦点或内容顺序；首页推荐仍由A01管理。</p>
    <div class="mini-settings-actions">
        <x-filament::button wire:click="save" wire:loading.attr="disabled">保存草稿</x-filament::button>
        <x-filament::button wire:click="restorePrevious" color="gray" wire:confirm="将上一发布版本载入草稿？不会立即改变公开列表。" wire:loading.attr="disabled">上一版载入草稿</x-filament::button>
        <x-filament::button wire:click="publish" wire:confirm="确认发布这五项分类与推荐？仅影响小程序新请求，网站不变。" wire:loading.attr="disabled">检查并发布</x-filament::button>
        <x-filament::button wire:click="reloadDraft" color="gray" wire:confirm="重新加载会放弃尚未保存的修改。">重新加载</x-filament::button>
    </div>
    <p>草稿版本 {{ $revision }} · 发布版本 {{ $publishedVersion }} · 配置范围：仅小程序</p>
    @if($errors->any())
        <div role="alert"><p>尚未保存或发布，请检查：</p><ul>@foreach(array_unique($errors->all()) as $message)<li>{{ $message }}</li>@endforeach</ul></div>
    @endif
    <div class="mini-list-editor mini-settings-layout">
        <section>{{ $this->form }}<p class="mini-list-note">只改变三类列表；M07/M08详情内顺序不变。八主类来自项目既有定义，不在这里新建、改名或删除共享分类。</p></section>
        <aside class="mini-settings-preview"><h2 class="mini-settings-preview-title">列表草稿预览</h2>
            <label for="mini-list-preview-key">选择预览页面</label>
            <select id="mini-list-preview-key" wire:model.live="previewKey" class="mini-list-select">@foreach(array_intersect_key(\App\Services\MiniListSettings::PAGES, array_flip(['gallery', 'albums', 'topics'])) as $key => $definition)<option value="{{ $key }}">{{ $definition[0] }}</option>@endforeach</select>
            <div class="mini-settings-actions" style="margin:12px 0">
                <x-filament::button wire:click="refreshPreview" color="gray">更新草稿预览</x-filament::button>
                <x-filament::button wire:click="$set('previewTheme', '{{ $previewTheme === 'dark' ? 'light' : 'dark' }}')" color="gray">预览{{ $previewTheme === 'dark' ? '浅色' : '深色' }}</x-filament::button>
            </div>
            <p class="mini-list-note">真实公开内容的草稿预览，可继续加载；编辑配置后重新预览，预览不发布，不修改原内容，不代替微信页面交互验收。</p>
            @include('filament.partials.mini-list-preview')
        </aside>
    </div>

    @include('filament.partials.mini-config-history', ['scopes' => ['recommendations']])
</x-filament-panels::page>
