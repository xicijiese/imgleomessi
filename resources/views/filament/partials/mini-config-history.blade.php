@php
    $versions = \Illuminate\Support\Facades\Schema::hasTable('mini_config_versions')
        ? \Illuminate\Support\Facades\DB::table('mini_config_versions')->whereIn('scope', $scopes)->orderByDesc('created_at')->orderByDesc('id')->limit(20)->get(['scope','version','schema_version','created_at'])
        : collect();
@endphp
<x-filament::section heading="最近20条配置发布记录">
    <p>结构版本表示配置格式，发布版本表示本配置的发布次序；两者都不等于小程序客户端版本。恢复先载入草稿，核对预览并重新发布后才生效；历史快照不删除。草稿损坏时以建议值重新载入，已发布内容不会自动覆盖，请在保存发布前核对。</p>
    @forelse($versions as $entry)
        <p class="py-2 text-sm">{{ ['home'=>'首页','lists'=>'列表','recommendations'=>'分类与推荐','sharing'=>'外观与分享','site_info'=>'站点说明','runtime'=>'运行维护'][$entry->scope] ?? $entry->scope }} · 发布版 {{ $entry->version }} · 结构版 {{ $entry->schema_version }} · {{ $entry->created_at }}</p>
    @empty
        <p>暂无发布记录。</p>
    @endforelse
</x-filament::section>
