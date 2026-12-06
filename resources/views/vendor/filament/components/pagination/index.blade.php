@props([
    'currentPageOptionProperty' => 'tableRecordsPerPage',
    'extremeLinks' => false,
    'paginator',
    'pageOptions' => [],
])

@if (! ($this instanceof \Filament\Tables\Contracts\HasTable) || ! ($paginator instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator))
    @include('filament-native::components.pagination.index')
@else
    @php
        $currentPage = $paginator->currentPage();
        $lastPage = $paginator->lastPage();
        $pageName = $paginator->getPageName();
    @endphp
    <nav
        {{ $attributes->class(['admin-pagination']) }}
        aria-label="管理列表分页"
        wire:key="{{ $this->getId() }}.pagination.{{ $pageName }}.{{ $currentPage }}.{{ $lastPage }}.{{ $paginator->perPage() }}"
        x-data="{
            error: '',
            busy: false,
            async jump() {
                const value = this.$refs.pageInput.value.trim();
                const page = Number(value);
                this.error = '';
                if (!value) { this.error = '请输入要跳转的页码。'; return; }
                if (!/^-?\d+$/.test(value) || !Number.isSafeInteger(page)) { this.error = '页码必须是整数。'; return; }
                if (page < 1 || page > {{ $lastPage }}) { this.error = '请输入1至{{ $lastPage }}之间的页码。'; return; }
                if (this.busy) return;
                this.busy = true;
                try {
                    await $wire.setPage(page, @js($pageName));
                    this.$refs.pageInput.value = '';
                } catch {
                    this.error = '跳转失败，请稍后重试。';
                } finally { this.busy = false; }
            }
        }"
    >
        <div class="admin-pagination-summary">
            <span>共 <strong>{{ number_format($paginator->total()) }}</strong> 条</span>
            @if (count($pageOptions) > 1)
                <label class="admin-pagination-page-size">
                    每页
                    <select wire:model.live="{{ $currentPageOptionProperty }}" aria-label="每页条数">
                        @foreach ($pageOptions as $option)
                            <option value="{{ $option }}">{{ $option === 'all' ? '全部' : $option.' 条' }}</option>
                        @endforeach
                    </select>
                </label>
            @endif
        </div>
        <div class="admin-pagination-controls">
            <div class="admin-pagination-navigation">
                <x-filament::button color="gray" size="sm" :disabled="$currentPage <= 1" wire:click="setPage(1, '{{ $pageName }}')" wire:loading.attr="disabled">首页</x-filament::button>
                <x-filament::button color="gray" size="sm" :disabled="$currentPage <= 1" wire:click="previousPage('{{ $pageName }}')" wire:loading.attr="disabled">上一页</x-filament::button>
                <span class="admin-pagination-position" aria-live="polite">第 <strong>{{ $currentPage }}</strong> / {{ $lastPage }} 页</span>
                <x-filament::button color="gray" size="sm" :disabled="$currentPage >= $lastPage" wire:click="nextPage('{{ $pageName }}')" wire:loading.attr="disabled">下一页</x-filament::button>
                <x-filament::button color="gray" size="sm" :disabled="$currentPage >= $lastPage" wire:click="setPage({{ $lastPage }}, '{{ $pageName }}')" wire:loading.attr="disabled">末页</x-filament::button>
            </div>
            <form x-on:submit.prevent="jump()" class="admin-pagination-jump" novalidate>
                <label>
                    跳至
                    <input type="number" min="1" max="{{ $lastPage }}" step="1" x-ref="pageInput" x-on:input="error = ''" :aria-invalid="!!error" aria-describedby="{{ $this->getId() }}-{{ $pageName }}-page-error" aria-label="跳转页码" placeholder="页码">
                    页
                </label>
                <x-filament::button type="submit" size="sm" x-bind:disabled="busy" wire:loading.attr="disabled">跳转</x-filament::button>
            </form>
        </div>
        <p id="{{ $this->getId() }}-{{ $pageName }}-page-error" class="admin-pagination-error" x-show="error" x-text="error" role="alert" x-cloak></p>
    </nav>
@endif
