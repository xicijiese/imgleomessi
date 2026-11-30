<x-filament-panels::page class="mini-settings-page">
    @if (!$ready)
        <x-filament::section heading="小程序账号数据尚未准备好">
            <p>请先按开发计划备份并完成账号和协议数据迁移，再重新打开本页。当前不会自动建表或修改网站数据。</p>
        </x-filament::section>
    @else
        @php($infoLabels = ['lead'=>'档案简介','background'=>'建立档案的原因','collect'=>'影像收集说明','details'=>'资料补充说明','community'=>'共同维护说明','recruit_intro'=>'招募共建者说明','recruit_conditions'=>'参与条件与说明','copyright'=>'版权与下架受理说明','operator'=>'运营主体','email'=>'公开联系邮箱','wechat'=>'管理员微信'])
        <div class="mini-settings-layout">
        <div class="mini-settings-sections">
        <x-filament::section heading="运行与维护">
            <p>仅暂停小程序业务接口，网站和后台继续运行；协议、联系方式和必要退出仍可访问。发布版 {{ $runtimeVersion }}，草稿修订 {{ $runtimeRevision }}。</p>
            <label class="mini-settings-check"><input type="checkbox" wire:model="runtime.maintenance">开启小程序维护</label>
            <label class="mini-settings-field">维护提示<input class="mini-settings-input" type="text" maxlength="200" wire:model="runtime.message"></label>
            @error('runtime')<p role="alert">{{ $message }}</p>@enderror
            @error('message')<p role="alert">{{ $message }}</p>@enderror
            <div class="mini-settings-actions"><x-filament::button wire:click="saveRuntime">保存运行草稿</x-filament::button><x-filament::button color="warning" wire:click="saveRuntime(true)" wire:confirm="确认只发布小程序维护设置？网站和后台不受此开关影响。">检查并发布运行设置</x-filament::button><x-filament::button color="gray" wire:click="restoreRuntime">上一运行版载入草稿</x-filament::button><x-filament::button color="gray" wire:click="reloadRuntime">重新读取运行设置</x-filament::button></div>
        </x-filament::section>
        <x-filament::section heading="站点说明与联系">
            <p class="mb-4 text-sm text-gray-500">仅维护小程序M25关于、联系及版权下架说明，不替换WEB说明或协议；草稿不公开。当前发布版 {{ $infoVersion }}。</p>
            <div class="mini-settings-info-fields">
            @foreach ($infoLabels as $field => $label)
                <label class="mini-settings-field {{ in_array($field, ['operator','email','wechat']) ? 'mini-settings-contact' : '' }}">{{ $label }}<textarea wire:model="info.{{ $field }}" rows="{{ in_array($field, ['operator','email','wechat']) ? 2 : 4 }}" class="mini-settings-input"></textarea>
                    @error($field)<span role="alert">{{ $message }}</span>@enderror
                </label>
            @endforeach
            </div>
            @error('info')<p class="text-sm text-danger-600">{{ $message }}</p>@enderror
            <div class="mini-settings-actions"><x-filament::button wire:click="saveInfo" wire:loading.attr="disabled">保存说明草稿</x-filament::button><x-filament::button color="warning" wire:click="saveInfo(true)" wire:confirm="确认只发布这些小程序说明与公开联系方式？不会发布协议正文。" wire:loading.attr="disabled">检查并发布说明</x-filament::button><x-filament::button color="gray" wire:click="reloadInfo" wire:confirm="重新读取会放弃尚未保存的说明修改，是否继续？">重新读取说明</x-filament::button></div>
        <x-filament::button color="gray" wire:click="restoreInfo" wire:confirm="确认上一版说明载入草稿，检查并发布后才生效？">上一说明版载入草稿</x-filament::button>
        </x-filament::section>
        <x-filament::section heading="协议与隐私">
            <p class="mb-4 text-sm text-gray-500">两份协议各自保存、核对和发布，操作当前页签不会保存或清空另一份内容。保存未改动的草稿会保留核对勾选；修改正文、版本号或生效日期后需重新核对。首次使用账号功能前，两份协议都须有已发布版本。</p>
            @php($agreementErrors = collect($errors->getMessages())->filter(fn ($messages, $field) => str_starts_with($field, 'data.terms.') || str_starts_with($field, 'data.privacy.')))
            @if ($agreementErrors->isNotEmpty())
                <div role="alert" class="mb-4 text-sm text-danger-600">
                    <p>本次操作未完成，请检查以下项目；已输入的内容仍保留。</p>
                    <ul class="list-inside list-disc">
                        @foreach ($agreementErrors as $field => $messages)
                            @foreach ($messages as $message)
                                <li>{{ str_starts_with($field, 'data.privacy.') ? '隐私政策' : '用户协议' }}：{{ $message }}</li>
                            @endforeach
                        @endforeach
                    </ul>
                </div>
            @endif
            <div x-data="{ agreementTab: $wire.entangle('previewType').live }">
                <div class="mini-settings-preview-nav" role="tablist" aria-label="选择协议">
                    @foreach (['terms' => '用户协议', 'privacy' => '隐私政策'] as $type => $title)
                        <button type="button" role="tab" id="agreement-tab-{{ $type }}" aria-controls="agreement-panel-{{ $type }}" x-on:click="agreementTab = '{{ $type }}'" x-bind:aria-selected="agreementTab === '{{ $type }}'" x-bind:aria-pressed="agreementTab === '{{ $type }}'">{{ $title }}</button>
                    @endforeach
                </div>
                @foreach (['terms' => '用户协议', 'privacy' => '隐私政策'] as $type => $title)
                    <div id="agreement-panel-{{ $type }}" role="tabpanel" aria-labelledby="agreement-tab-{{ $type }}" x-show="agreementTab === '{{ $type }}'" x-cloak wire:key="agreement-panel-{{ $type }}">
                        @if ($published[$type] ?? null)
                            <p class="mini-settings-note">当前已发布版本：{{ $published[$type]['version'] }} · 生效日期：{{ $published[$type]['effective_on'] }} · 发布时间：{{ $published[$type]['published_at'] }}</p>
                        @else
                            <p class="mini-settings-note">{{ $title }}尚未发布。</p>
                        @endif
                        @if ($drafts[$type]['published'] ?? false)
                            <p class="mini-settings-note">下方为已发布正文，只读保留；修改时请主动另建版本草稿，历史版本不会覆盖。</p>
                        @else
                            <p class="mini-settings-note">正在编辑{{ $title }}草稿；保存不会改变线上正文。</p>
                        @endif
                        <form wire:submit="save('{{ $type }}')">
                            {{ $type === 'terms' ? $this->termsForm : $this->privacyForm }}
                            <div class="mini-settings-actions">
                                @if ($drafts[$type]['published'] ?? false)
                                    <x-filament::button type="button" wire:click="startNewVersion('{{ $type }}')" wire:loading.attr="disabled">另建版本草稿</x-filament::button>
                                @else
                                    <x-filament::button type="submit" wire:loading.attr="disabled">保存{{ $title }}草稿</x-filament::button>
                                    <x-filament::button type="button" color="warning" wire:click="publish('{{ $type }}')" wire:confirm="确认已人工核对当前{{ $title }}及生效日期，并发布到小程序？另一份协议不会改变。" wire:loading.attr="disabled">检查并发布{{ $title }}</x-filament::button>
                                @endif
                                <x-filament::button type="button" color="gray" wire:click="reloadDrafts('{{ $type }}')" wire:confirm="重新读取仅放弃当前{{ $title }}尚未保存的编辑，另一份内容不变。是否继续？" wire:loading.attr="disabled">重新读取{{ $title }}</x-filament::button>
                            </div>
                        </form>
                    </div>
                @endforeach
            </div>
        </x-filament::section>
        </div>
        <aside class="mini-settings-preview mini-settings-document" x-data="{ panel: 'runtime' }">
            <h2 class="mini-settings-preview-title">基础与运行 · 草稿预览</h2>
            <div class="mini-settings-preview-nav" aria-label="选择草稿预览内容">
                @foreach (['runtime' => '运行状态', 'info' => '站点说明', 'agreements' => '协议正文'] as $key => $label)
                    <button type="button" x-on:click="panel = '{{ $key }}'" x-bind:aria-pressed="panel === '{{ $key }}'">{{ $label }}</button>
                @endforeach
            </div>
            <div class="mini-settings-actions"><x-filament::button color="gray" wire:click="$refresh">更新草稿预览</x-filament::button></div>
            <p class="mini-settings-note">编辑后点击更新，预览不会保存或发布设置。</p>
            <div x-show="panel === 'runtime'">
                <h3 class="mini-settings-preview-title">{{ ($runtime['maintenance'] ?? false) ? '小程序维护中' : '小程序正常运行' }}</h3>
                <p>维护时提示：{{ $runtime['message'] ?? '' }}</p>
                <p class="mini-settings-note">仅影响小程序业务接口，网站和后台继续运行。</p>
            </div>
            <div x-show="panel === 'info'" x-cloak>
                @foreach ($infoLabels as $field => $label)
                    @if(filled($info[$field] ?? null))
                        <h3 class="mini-settings-preview-title">{{ $label }}</h3>
                        <p class="mini-settings-document-body">{{ $info[$field] }}</p>
                    @endif
                @endforeach
            </div>
            <div x-show="panel === 'agreements'" x-cloak>
        <x-filament::section heading="协议草稿预览">
            <div class="mini-settings-actions">
                <x-filament::button color="gray" wire:click="$set('previewType', 'terms')">用户协议</x-filament::button>
                <x-filament::button color="gray" wire:click="$set('previewType', 'privacy')">隐私政策</x-filament::button>
            </div>
            @php($document = $data[$previewType === 'privacy' ? 'privacy' : 'terms'] ?? [])
            <p class="text-sm text-gray-500">草稿版本：{{ $document['version'] ?? '未填写' }} · 生效日期：{{ $document['effective_on'] ?? '未填写' }}</p>
            <div class="mini-settings-document-body">{{ $document['content'] ?? '' }}</div>
            <p class="mt-4 text-sm text-gray-500">此处只核对草稿文字，不代替M25明暗样式或微信实际阅读效果验收。</p>
        </x-filament::section>
            </div>
        </aside>
        </div>
        <x-filament::section heading="最近发布记录">
            @forelse ($history as $record)
                <p class="py-2 text-sm">{{ $record['type'] === 'terms' ? '用户协议' : '隐私政策' }} · {{ $record['version'] }} · 生效日期 {{ $record['effective_on'] ?? '历史未登记' }} · 发布 {{ $record['published_at'] }}</p>
            @empty
                <p class="text-sm text-gray-500">尚未发布小程序协议。</p>
            @endforelse
        </x-filament::section>
    @endif
    @include('filament.partials.mini-config-history', ['scopes' => ['site_info', 'runtime']])
</x-filament-panels::page>
