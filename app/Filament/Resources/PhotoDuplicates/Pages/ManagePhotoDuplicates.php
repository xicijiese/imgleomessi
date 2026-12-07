<?php

namespace App\Filament\Resources\PhotoDuplicates\Pages;

use App\Filament\Resources\PhotoDuplicates\PhotoDuplicateResource;
use App\Jobs\ProcessPhotoGovernance;
use App\Models\Photo;
use App\Models\PhotoGovernanceRun;
use App\Services\PhotoSimilarityService;
use App\Services\QueueWorkerStatus;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Bus;
use Livewire\Attributes\Locked;
use Throwable;

class ManagePhotoDuplicates extends ManageRecords
{
    protected static string $resource = PhotoDuplicateResource::class;

    #[Locked]
    public ?int $progressRunId = null;

    protected function scanType(): string
    {
        return 'duplicates';
    }

    public function getSubheading(): ?string
    {
        return '检查仅列出结果，由你选择保留与删除；不会自动清理图片。进度和结果可在任务弹窗查看。';
    }

    protected function makeTable(): Table
    {
        return parent::makeTable()->poll('10s');
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('groups')->label('开始检查')
            ->requiresConfirmation()->modalWidth('3xl')->stickyModalHeader()->stickyModalFooter()
            ->modalDescription('默认只检查尚未完成查重或文件变更的图片，并与历史图库比较。全量重查用于维护；缺少指纹时可能读取原图并产生COS请求或流量费用。不自动删除图片。')
            ->schema([Select::make('scan_mode')->label('检查范围')->options([
                'incremental' => '检查新增或变更图片（推荐）',
                'retry' => '重试最近任务的失败图片',
                'full' => '全量重新检查',
            ])->default('incremental')->required()])
            ->action(function (array $data): void {
                abort_unless(auth()->user()?->isAdministrator(), 403);
                $existing = PhotoGovernanceRun::where('type', 'duplicates')
                    ->whereIn('status', ['pending', 'running'])->latest('id')->first();
                if ($existing) {
                    Notification::make()->warning()->title('已有任务进行中，已打开该任务进度，不会重复提交')->send();
                    $this->openProgress($existing->id);

                    return;
                }
                $maxId = Photo::max('id') ?? 0;
                $mode = $data['scan_mode'] ?? 'incremental';
                $scope = Photo::where('status', '!=', 'archived')->where('id', '<=', $maxId);
                if ($mode === 'incremental') {
                    $scope->whereDoesntHave('analysisResult', fn ($q) => $q->whereNotNull('duplicate_checked_at')->where('duplicate_version', PhotoSimilarityService::DUPLICATE_VERSION));
                } elseif ($mode === 'retry') {
                    $previous = PhotoGovernanceRun::where('type', 'duplicates')->latest('id')->first();
                    $scope->whereIn('id', array_column($previous?->failures ?? [], 'photo_id'));
                }
                $ids = $scope->orderBy('id')->pluck('id')->all();
                if ($ids === []) {
                    Notification::make()->success()->title('没有需要检查的图片')->send();

                    return;
                }
                $run = PhotoGovernanceRun::create([
                    'type' => $this->scanType(),
                    'operated_by' => auth()->id(),
                    'max_photo_id' => $maxId,
                    'total_count' => count($ids),
                    'scan_mode' => $mode,
                    'photo_ids' => $ids,
                ]);
                try {
                    Bus::dispatch(new ProcessPhotoGovernance($run->id));
                } catch (Throwable $exception) {
                    report($exception);
                    $run->update(['status' => 'failed', 'error_message' => '任务提交失败，请检查队列连接后重试。']);
                }
                $this->openProgress($run->id);
            }),
            Action::make('viewProgress')->label('查看最近进度')->color('gray')
                ->visible(fn (): bool => $this->latestRunId() !== null)
                ->action(function (): void {
                    abort_unless(auth()->user()?->isAdministrator(), 403);
                    $runId = $this->latestRunId();
                    abort_unless($runId, 404);
                    $this->openProgress($runId);
                }),
        ];
    }

    private function latestRunId(): ?int
    {
        return $this->progressRunId ?? PhotoGovernanceRun::where('type', $this->scanType())->latest('id')->value('id');
    }

    private function openProgress(int $runId): void
    {
        $this->progressRunId = $runId;
        $this->replaceMountedAction('progress', ['runId' => $runId]);
    }

    public function progressAction(): Action
    {
        return Action::make('progress')->authorize(fn (): bool => auth()->user()?->isAdministrator() ?? false)
            ->modalHeading('任务进度与结果')->modalWidth('3xl')->stickyModalHeader()->stickyModalFooter()
            ->modalContent(fn (array $arguments): View => $this->progressView($arguments))
            ->modalSubmitAction(false)->modalCancelActionLabel('关闭')->closeModalByClickingAway(false);
    }

    private function progressView(array $arguments): View
    {
        abort_unless(auth()->user()?->isAdministrator(), 403);
        $run = PhotoGovernanceRun::where('type', 'duplicates')
            ->findOrFail((int) ($arguments['runId'] ?? 0));

        return view('filament.photos.scan-progress', [
            'run' => $run,
            'workerAvailable' => app(QueueWorkerStatus::class)->available(),
            'existingPhotoIds' => Photo::whereIn('id', array_column($run->failures ?? [], 'photo_id'))->pluck('id')->all(),
        ]);
    }
}
