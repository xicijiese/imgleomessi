<x-filament-panels::page class="mini-settings-page">
    @php
        $shortcutIcons = ['M02' => 'image', 'M03' => 'images', 'M04' => 'layout-grid', 'M06' => 'image', 'M08' => 'layout-grid', 'M25' => 'info', 'M26' => 'history', 'recruit' => 'users-round'];
        $previewIcon = static function (string $name): \Illuminate\Support\HtmlString {
            $allowed = ['share-2', 'search', 'bell', 'house', 'image', 'images', 'layout-grid', 'user-round', 'info', 'history', 'users-round'];
            $name = in_array($name, $allowed, true) ? $name : 'info';
            $path = base_path('miniprogram/assets/icons/lucide/'.$name.'.svg');
            return new \Illuminate\Support\HtmlString('<span class="mini-preview-icon" aria-hidden="true" data-mini-icon="'.$name.'">'.(is_file($path) ? file_get_contents($path) : '').'</span>');
        };
    @endphp
    <p>仅配置小程序首页。草稿不公开，发布和恢复不会改动网站首页、Filament品牌或用户外观偏好。</p>
    <div class="mini-settings-actions">
        <x-filament::button wire:click="save" wire:loading.attr="disabled">保存草稿</x-filament::button>
        <x-filament::button wire:click="restorePrevious" color="gray" wire:confirm="确认将上一版载入草稿？当前草稿会被替换，检查并发布后才生效。" wire:loading.attr="disabled">上一发布版载入草稿</x-filament::button>
        <x-filament::button wire:click="publish" wire:loading.attr="disabled">检查并发布</x-filament::button>
        <x-filament::button wire:click="reloadDraft" color="gray" wire:confirm="重新加载会放弃尚未保存的修改。">重新加载</x-filament::button>
    </div>
    <p>草稿版本 {{ $revision }} · 发布版本 {{ $publishedVersion }} · 配置范围：仅小程序</p>
    @if($errors->any())
        <div role="alert" class="mini-config-errors">
            <p>设置尚未保存或发布，请检查以下问题：</p>
            <ul>
                @foreach(array_unique($errors->all()) as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        </div>
    @endif
    <div class="mini-editor-layout mini-settings-layout">
        <div>{{ $this->form }}</div>
        <section class="mini-settings-preview">
            <div class="mini-settings-actions">
                <x-filament::button wire:click="refreshPreview" color="gray">更新草稿预览</x-filament::button>
                <x-filament::button wire:click="$set('previewTheme', '{{ $previewTheme === 'dark' ? 'light' : 'dark' }}')" color="gray">预览{{ $previewTheme === 'dark' ? '浅色' : '深色' }}</x-filament::button>
            </div>
            <p class="mini-preview-caption">小程序首页 · 草稿预览</p>
            @if($previewData)
                <div class="mini-home-preview {{ $previewTheme === 'light' ? 'mini-preview-light' : '' }}" x-data="{ socialIndex: null, copyMessage: '' }">
                    <div class="mini-preview-search"><span>{{ $previewIcon('share-2') }} 分享</span><span>{{ $previewIcon('search') }} 搜索梅西影像</span><span>•••　◎</span></div>
                    @if($previewData['banners'])
                        <img style="object-position:{{ $previewData['banners'][0]['focal']['x'] ?? 50 }}% {{ $previewData['banners'][0]['focal']['y'] ?? 50 }}%" class="mini-preview-hero" src="{{ $previewData['banners'][0]['image_url'] }}" alt="{{ $previewData['banners'][0]['title'] }}" />
                    @endif
                    <div class="mini-preview-shortcuts" style="flex-wrap:wrap">
                        @foreach($previewData['shortcuts'] as $item)
                            <div @if($item['target']['page'] === 'SOCIAL') role="button" tabindex="0" aria-label="预览{{ $item['title'] }}弹窗" x-on:click="socialIndex = {{ $loop->index }}; copyMessage = ''" x-on:keydown.enter.prevent="socialIndex = {{ $loop->index }}" x-on:keydown.space.prevent="socialIndex = {{ $loop->index }}" @endif style="flex:0 0 {{ count($previewData['shortcuts']) <= 5 ? 100 / max(1, count($previewData['shortcuts'])) : 25 }}%;margin-bottom:12px"><span>@if($item['icon_url'] ?? null)<img class="mini-shortcut-cover" src="{{ $item['icon_url'] }}" alt=""/>@else{{ $previewIcon($shortcutIcons[($item['target']['page'] === 'M25' && ($item['target']['section'] ?? null) === 'recruit') ? 'recruit' : $item['target']['page']] ?? 'info') }}@endif</span>{{ $item['title'] }}</div>
                        @endforeach
                    </div>
                    @foreach($previewData['shortcuts'] as $shortcut)
                        @if($shortcut['target']['page'] === 'SOCIAL')
                            <div class="mini-social-mask" x-cloak x-show="socialIndex === {{ $loop->index }}" x-on:keydown.escape.window="socialIndex = null">
                                <section class="mini-social-dialog" role="dialog" aria-label="{{ $shortcut['target']['dialog']['title'] }}">
                                    <h3>{{ $shortcut['target']['dialog']['title'] }}</h3>
                                    <p>复制账号后，前往对应平台搜索或在浏览器打开网址。</p>
                                    <div class="mini-social-list">
                                        @forelse($shortcut['target']['dialog']['items'] as $account)
                                            <div class="mini-social-row">
                                                <span class="mini-social-icon">@if($account['icon_url'])<img src="{{ $account['icon_url'] }}" alt=""/>@else{{ $previewIcon('users-round') }}@endif</span>
                                                <div><small>{{ $account['platform'] }}</small><span>{{ $account['account'] }}</span></div>
                                                <button type="button" x-on:click="navigator.clipboard.writeText(@js($account['account'])).then(() => copyMessage = '已复制').catch(() => copyMessage = '浏览器未允许复制')">复制</button>
                                            </div>
                                        @empty
                                            <p>暂无社交媒体账号</p>
                                        @endforelse
                                    </div>
                                    <p role="status" x-show="copyMessage" x-text="copyMessage"></p>
                                    <button type="button" class="mini-social-close" x-on:click="socialIndex = null">关闭</button>
                                </section>
                            </div>
                        @endif
                    @endforeach
                    @if($previewData['notices'])<div class="mini-preview-notice">{{ $previewIcon('bell') }} {{ $previewData['notices'][0]['title'] }}　›</div>@endif
                    @if($previewData['topics'])
                        <h3>热门专题</h3><div class="mini-preview-topics">
                            @foreach($previewData['topics'] as $item)
                                <div>@if($item['image_url'])<img src="{{ $item['image_url'] }}" alt=""/>@endif<span>{{ $item['title'] }}</span></div>
                            @endforeach
                        </div>
                    @endif
                    <div class="mini-preview-heading"><h3>最新照片</h3><span>{{ collect($previewData['menus'])->pluck('title')->implode('　') }}</span></div>
                    @php
                        $photoColumns = [[], []];
                        $columnHeights = [0, 0];
                        foreach ($previewData['photos']['data'] as $photo) {
                            $side = $columnHeights[0] <= $columnHeights[1] ? 0 : 1;
                            $photoColumns[$side][] = $photo;
                            $columnHeights[$side] += ($photo['width'] ?? 0) > 0 && ($photo['height'] ?? 0) > 0 ? $photo['height'] / $photo['width'] : 1;
                        }
                    @endphp
                    <div class="mini-preview-photos">
                        @foreach($photoColumns as $column)
                            <div class="mini-preview-photo-column">
                                @foreach($column as $item)
                                    @if($item['image_url'])<img src="{{ $item['image_url'] }}" alt="{{ $item['title'] }}"/>@endif
                                @endforeach
                            </div>
                        @endforeach
                    </div>
                    @if(!$previewData['photos']['data'])<p>暂无公开照片</p>@endif
                    <div class="mini-preview-tabs">
                        @foreach(['house' => '首页', 'image' => '图库', 'images' => '相册', 'layout-grid' => '专题', 'user-round' => '我的'] as $icon => $label)
                            <div>{{ $previewIcon($icon) }}<span>{{ $label }}</span></div>
                        @endforeach
                    </div>
                </div>
            @endif
            <p class="mini-preview-caption">预览使用当前草稿和公开数据。明暗切换仅用于预览；真实轮播、公告阅读、菜单切换及微信胶囊以原生端验收为准。</p>
        </section>
    </div>
    <style>
        .mini-config-errors{padding:12px 16px;border:1px solid #b45309;border-radius:12px;background:#fffbeb;color:#78350f}.mini-config-errors p{font-weight:600}.mini-config-errors ul{list-style:disc;padding-left:20px;margin-top:6px}
        .mini-editor-layout{display:grid;grid-template-columns:minmax(0,1fr) 390px;gap:24px;align-items:start}.mini-preview-caption{font-size:13px;margin:12px 0;color:#6b6455}.mini-home-preview{--bg:#171717;--surface:#252525;--ink:#fff9e5;--muted:#ffe999;--circle:#665000;--circle2:#997800;--circle3:#332800;--circle-ink:#fff4cc;--selected:#ffd333;background:var(--bg);color:var(--ink);padding:16px 14px;border-radius:28px;border:1px solid #997800;font-size:13px;overflow:hidden}.mini-preview-light{--bg:#fffdf7;--surface:#fff9e5;--ink:#241c00;--muted:#665000;--circle:#ffe999;--circle2:#ffde66;--circle3:#fff4cc;--circle-ink:#665000;--selected:#665000}.mini-preview-search{display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:16px}.mini-preview-search>span:nth-child(2){flex:1;padding:8px 10px;border-radius:24px;background:var(--surface);color:var(--muted)}.mini-preview-hero{width:100%;height:188px;object-fit:cover;border-radius:15px}.mini-preview-shortcuts{display:flex;margin:18px 0 15px;gap:4px}.mini-preview-shortcuts>div{flex:1;text-align:center;font-size:12px}.mini-preview-shortcuts>div>span{width:48px;height:48px;border-radius:50%;display:grid;place-items:center;background:var(--circle);margin:0 auto 7px;font-size:22px}.mini-preview-notice{background:var(--surface);border-radius:11px;height:44px;line-height:44px;padding:0 11px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.mini-home-preview h3{font-size:17px;font-weight:600;margin:20px 0 10px}.mini-preview-topics{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:9px}.mini-preview-topics>div{position:relative;overflow:hidden;background:var(--surface);height:118px;border-radius:11px}.mini-preview-topics img{width:100%;height:100%;object-fit:cover}.mini-preview-topics span{position:absolute;bottom:0;padding:12px 8px;background:#17171799;color:#fff9e5;width:100%}.mini-preview-heading{display:flex;align-items:center;justify-content:space-between;gap:8px}.mini-preview-heading span{color:var(--muted);font-size:11px}.mini-preview-photos{display:flex;align-items:flex-start;gap:8px}.mini-preview-photo-column{flex:1;min-width:0}.mini-preview-photos img{width:100%;break-inside:avoid;border-radius:9px;margin-bottom:8px}.mini-preview-tabs{padding-top:16px;text-align:center;color:var(--muted)}@media(max-width:1100px){.mini-editor-layout{grid-template-columns:minmax(0,1fr)}.mini-home-preview{max-width:390px}}
        .mini-preview-icon{display:inline-flex;vertical-align:middle;flex:none}.mini-preview-icon svg{display:block;width:20px;height:20px}.mini-preview-search>span{display:flex;align-items:center;gap:4px;white-space:nowrap}.mini-preview-search>span:first-child{width:52px}.mini-preview-search .mini-preview-icon svg{width:15px;height:15px}.mini-preview-shortcuts>div>span{color:var(--circle-ink)}.mini-preview-shortcuts>div:nth-child(2)>span{background:var(--circle2)}.mini-preview-shortcuts>div:nth-child(3)>span{background:var(--circle3)}.mini-preview-shortcuts .mini-preview-icon svg{width:22px;height:22px}.mini-preview-notice .mini-preview-icon{margin-right:6px}.mini-preview-notice svg{width:14px;height:14px}.mini-preview-tabs{display:flex;justify-content:space-around}.mini-preview-tabs>div{display:flex;flex-direction:column;align-items:center;gap:4px;font-size:11px}.mini-preview-tabs>div:first-child{color:var(--selected)}
        .mini-preview-shortcuts>div>span{overflow:hidden;position:relative}.mini-preview-shortcuts .mini-shortcut-cover{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;display:block}
        .mini-home-preview{position:relative}.mini-preview-shortcuts [role=button]{cursor:pointer}.mini-social-mask{position:absolute;inset:0;z-index:5;background:#17171799;display:flex;align-items:center;justify-content:center;padding:18px;min-height:480px}.mini-social-dialog{background:var(--bg);border:1px solid var(--circle);border-radius:15px;padding:18px;width:100%;max-height:90%;display:flex;flex-direction:column}.mini-social-dialog h3{margin:0 0 12px}.mini-social-dialog p{color:var(--muted);font-size:12px;margin-bottom:14px}.mini-social-list{overflow:auto;max-height:380px}.mini-social-row{display:flex;align-items:center;gap:10px;padding:13px 0;border-top:1px solid var(--circle)}.mini-social-icon{width:40px;height:40px;flex:none;display:grid;place-items:center;border-radius:10px;overflow:hidden;background:var(--surface)}.mini-social-icon img{width:100%;height:100%;object-fit:cover}.mini-social-row>div{flex:1;min-width:0;overflow-wrap:anywhere}.mini-social-row small,.mini-social-row>div>span{display:block}.mini-social-row small{color:var(--muted)}.mini-social-row button{min-height:44px;padding:6px 10px;border:1px solid var(--circle);border-radius:9px;background:var(--surface);color:var(--ink)}.mini-social-close{display:flex;align-items:center;justify-content:center;width:100%;min-height:44px;margin-top:16px;border-radius:11px;background:#ffc800;color:#241c00;font-weight:600;flex:none}
    </style>
    @include('filament.partials.mini-config-history', ['scopes' => ['home']])
</x-filament-panels::page>
