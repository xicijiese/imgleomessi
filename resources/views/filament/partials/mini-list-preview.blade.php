            <div class="mini-list-phone {{ $previewTheme === 'light' ? 'mini-list-light' : '' }}">
                <h2>{{ \App\Services\MiniListSettings::PAGES[$previewKey][0] ?? '列表预览' }}</h2>
                @if($previewMessage)<p>{{ $previewMessage }}</p>@endif
                @if($previewData)
                    @php
                        $isPhotos = in_array($previewKey, ['gallery', 'album'], true);
                        $items = $previewData[$isPhotos ? 'photos' : ($previewKey === 'topics' ? 'topics' : 'albums')]['data'];
                        $collection = $isPhotos ? 'photos' : ($previewKey === 'topics' ? 'topics' : 'albums');
                        $hasMore = $previewData[$collection]['has_more'] ?? false;
                        $total = $previewData['photos']['total'] ?? $previewData['albums']['total'] ?? $previewData['topics']['total'] ?? $previewData['album']['count'] ?? $previewData['topic']['count'] ?? 0;
                    @endphp
                    @if($previewKey === 'album')<h3>{{ $previewData['album']['title'] }}</h3><p>{{ $total }} 张公开影像</p>@endif
                    @if($previewKey === 'topic')
                        @if($previewData['topic']['image_url'])<img class="mini-list-topic-hero" src="{{ $previewData['topic']['image_url'] }}" alt=""/>@endif
                        <h3>{{ $previewData['topic']['title'] }}</h3><p>{{ $total }} 本关联相册</p><p class="mini-list-intro">{{ $previewData['topic']['description'] }}</p><h3>相关相册</h3>
                    @endif
                    @if(!count($items))<div class="mini-list-empty">{{ $previewKey === 'topic' ? '暂无关联相册' : '暂无可展示内容' }}</div>@endif
                    @if($previewKey === 'gallery')
                        @php
                            $columns = [[], []]; $heights = [0, 0];
                            foreach ($items as $item) { $column = $heights[0] <= $heights[1] ? 0 : 1; $columns[$column][] = $item; $heights[$column] += ($item['width'] ?? 0) > 0 && ($item['height'] ?? 0) > 0 ? $item['height'] / $item['width'] : 1; }
                        @endphp
                        <div class="mini-list-waterfall">@foreach($columns as $column)<div>@foreach($column as $item)<div class="mini-list-photo">@if($item['image_url'])<img src="{{ $item['image_url'] }}" style="object-position:{{ $item['focal']['x'] ?? 50 }}% {{ $item['focal']['y'] ?? 50 }}%" alt="{{ $item['title'] }}"/>@else<span>展示图待补充</span>@endif</div>@endforeach</div>@endforeach</div>
                    @else
                        <div class="{{ $previewKey === 'topics' ? 'mini-list-topics' : 'mini-list-grid' }}">
                            @foreach($items as $item)
                                <article class="mini-list-card {{ $previewKey === 'album' ? 'mini-list-thumb' : '' }}">
                                    <div class="{{ !$isPhotos && $previewKey !== 'topics' ? 'mini-list-album-cover' : '' }}">@if($item['image_url'])<img src="{{ $item['image_url'] }}" style="object-position:{{ $item['focal']['x'] ?? 50 }}% {{ $item['focal']['y'] ?? 50 }}%" alt="{{ $item['title'] }}"/>@else<div class="mini-list-placeholder">封面待补充</div>@endif</div>
                                    @if(!$isPhotos)<h3>{{ $item['title'] }}{{ $previewKey === 'topics' ? ' ›' : '' }}</h3>@if($previewKey === 'topics')<p>{{ $item['description'] }}</p>@else<p>{{ $item['count'] }} 张公开影像</p>@endif @endif
                                </article>
                            @endforeach
                        </div>
                    @endif
                    <p class="mini-list-end">已展示 {{ count($items) }} / {{ $total }} {{ $isPhotos ? '张' : ($previewKey === 'topics' ? '个专题' : '本相册') }}</p>
                    @if($previewMoreError)<p role="alert" class="mini-list-end">{{ $previewMoreError }}</p>@endif
                    @if($hasMore)
                        <button type="button" class="mini-preview-more" wire:click="loadPreviewMore" wire:loading.attr="disabled" wire:target="loadPreviewMore"><span wire:loading.remove wire:target="loadPreviewMore">{{ $previewMoreError ? '重试加载' : '加载更多' }}</span><span wire:loading wire:target="loadPreviewMore">正在加载…</span></button>
                    @else<p class="mini-list-end">已展示全部可用内容。</p>@endif
                @endif
            </div>
    <style>
        .mini-list-editor{display:grid;grid-template-columns:minmax(0,1fr) minmax(300px,390px);gap:28px;align-items:start}.mini-list-note{font-size:13px;line-height:1.8;opacity:.75;margin:16px 0}.mini-list-select{display:block;width:100%;padding:10px;border:1px solid #a1a1aa;border-radius:8px;background:transparent;color:inherit}.mini-list-phone{--bg:#171717;--ink:#fff9e5;--muted:#ffde66;--line:#665000;--soft:#332800;background:var(--bg);color:var(--ink);border:1px solid var(--line);border-radius:30px;padding:22px 16px;max-height:760px;overflow:auto}.mini-list-light{--bg:#fffdf7;--ink:#241c00;--muted:#665000;--line:#e3d8b8;--soft:#fff4cc}.mini-list-phone h2{font-size:19px;font-weight:600;margin-bottom:20px}.mini-list-phone h3{font-size:14px;font-weight:600;line-height:1.6;overflow-wrap:anywhere;margin:9px 0 4px}.mini-list-phone p{font-size:12px;color:var(--muted);line-height:1.8}.mini-list-grid,.mini-list-waterfall{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:20px 13px}.mini-list-grid img,.mini-list-placeholder{display:block;width:100%;height:155px;object-fit:cover;border-radius:11px;background:var(--soft)}.mini-list-album-cover{position:relative;padding:0 5px 6px 0}.mini-list-album-cover:before{content:'';position:absolute;inset:6px 0 0 6px;background:var(--soft);border:1px solid var(--line);border-radius:11px}.mini-list-album-cover img,.mini-list-placeholder{position:relative}.mini-list-thumb img{height:155px}.mini-list-topics{display:flex;flex-direction:column;gap:25px}.mini-list-topics img,.mini-list-topic-hero{width:100%;height:180px;object-fit:cover;border-radius:12px}.mini-list-topics h3{font-size:16px}.mini-list-photo{margin-bottom:8px;border-radius:10px;overflow:hidden;background:var(--soft)}.mini-list-photo img{width:100%;display:block}.mini-list-intro{margin:14px 0 20px;white-space:pre-wrap}.mini-list-empty{padding:50px 0;text-align:center;font-size:14px;color:var(--muted)}.mini-list-end{text-align:center;margin-top:24px}@media(max-width:1000px){.mini-list-editor{grid-template-columns:minmax(0,1fr)}.mini-list-editor aside{max-width:430px}}
        .mini-preview-more{display:block;min-height:44px;padding:8px 20px;margin:16px auto 0;border:1px solid var(--line);border-radius:12px;color:var(--ink);background:var(--bg);font-size:13px}.mini-preview-more:disabled{opacity:.6;cursor:wait}
    </style>
