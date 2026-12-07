<?php

namespace Tests\Feature;

use App\Filament\Resources\PhotoDuplicates\Pages\ManagePhotoDuplicates;
use App\Jobs\ProcessPhotoAnalysisJob;
use App\Jobs\ProcessPhotoGovernance;
use App\Models\Photo;
use App\Models\PhotoAnalysisResult;
use App\Models\PhotoGovernanceRun;
use App\Models\PhotoSimilarityCandidate;
use App\Models\User;
use App\Services\PhotoProcessingService;
use App\Services\PhotoSimilarityGovernance;
use App\Services\PhotoSimilarityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class IncrementalDuplicateTest extends TestCase
{
    use RefreshDatabase;

    public function test_failed_match_stays_pending_and_does_not_stop_other_photos(): void
    {
        Queue::fake();
        $bad = $this->photo('0000000000000000');
        $good = $this->photo('0000000000000001');
        $service = \Mockery::mock(PhotoSimilarityService::class)->makePartial();
        $service->shouldReceive('generateCandidates')->withArgs(fn ($p) => $p->id === $bad->id)->once()->andThrow(new \RuntimeException('测试失败'));
        $service->shouldReceive('generateCandidates')->withArgs(fn ($p) => $p->id === $good->id)->once()->andReturn(0);
        $run = PhotoGovernanceRun::create(['type' => 'duplicates', 'operated_by' => User::factory()->create(['role' => 'admin'])->id,
            'photo_ids' => [$bad->id, $good->id], 'total_count' => 2, 'max_photo_id' => $good->id]);
        (new ProcessPhotoGovernance($run->id))->handle(app(PhotoSimilarityGovernance::class), $service);
        $this->assertSame(2, $run->fresh()->processed_count);
        $this->assertSame(1, $run->fresh()->failed_count);
        $this->assertSame($bad->id, $run->fresh()->failures[0]['photo_id']);
        $this->assertNull($bad->analysisResult()->first()->duplicate_checked_at);
    }

    public function test_hash_completion_queues_matching_and_worker_only_scans_snapshot(): void
    {
        Storage::fake('public');
        Queue::fake();
        $photo = $this->photo('0000000000000000');
        $file = UploadedFile::fake()->image('real.jpg');
        Storage::disk('public')->put($photo->original_key, file_get_contents($file->getPathname()));
        $processing = app(PhotoProcessingService::class);
        $this->assertSame('done', $processing->process($processing->createJob($photo, 'hash'))->status);
        $similarityJob = $photo->processingJobs()->where('type', 'similarity')->sole();
        Queue::assertPushed(ProcessPhotoAnalysisJob::class, fn ($job) => $job->processingJobId === $similarityJob->id);
        $other = $this->photo('ffffffffffffffff');
        $run = PhotoGovernanceRun::create(['type' => 'duplicates', 'operated_by' => User::factory()->create(['role' => 'admin'])->id,
            'photo_ids' => [$other->id], 'total_count' => 1, 'max_photo_id' => $other->id]);
        (new ProcessPhotoGovernance($run->id))->handle(app(PhotoSimilarityGovernance::class), app(PhotoSimilarityService::class));
        $this->assertSame(1, $run->fresh()->processed_count);
        $this->assertSame('done', $run->fresh()->status);
        $this->assertNull($photo->analysisResult()->first()->duplicate_checked_at);
        $this->assertNotNull($other->analysisResult()->first()->duplicate_checked_at);
    }

    private function photo(string $hash): Photo
    {
        $photo = Photo::create(['title' => '查重测试', 'original_key' => 'test/'.uniqid().'.jpg']);
        PhotoAnalysisResult::create(['photo_id' => $photo->id, 'perceptual_hash' => $hash, 'sha256_hash' => hash('sha256', $photo->original_key)]);

        return $photo;
    }

    public function test_new_photo_matches_history_and_preserves_reviewed_decisions(): void
    {
        $old = $this->photo('0000000000000000');
        $service = app(PhotoSimilarityService::class);
        $service->generateCandidates($old);
        $new = $this->photo('0000000000000001');
        $this->assertSame(1, $service->generateCandidates($new));
        $pair = PhotoSimilarityCandidate::sole();
        $pair->update(['status' => 'kept_separate']);
        $service->generateCandidates($new);
        $this->assertSame('kept_separate', $pair->fresh()->status);
        $this->assertNotNull($new->analysisResult()->first()->duplicate_checked_at);
    }

    public function test_unrelated_pairs_do_not_issue_per_pair_database_writes(): void
    {
        $photo = $this->photo('0000000000000000');
        foreach (range(1, 40) as $i) {
            $this->photo('ffffffffffffffff');
        }
        DB::enableQueryLog();
        app(PhotoSimilarityService::class)->generateCandidates($photo);
        $writes = collect(DB::getQueryLog())->filter(fn ($q) => preg_match('/^(insert|update|delete)/i', $q['query']));
        DB::disableQueryLog();
        $this->assertLessThanOrEqual(2, $writes->count());
        $this->assertDatabaseCount('photo_similarity_candidates', 0);
    }

    public function test_incremental_snapshot_skips_checked_photos_full_and_retry_are_explicit(): void
    {
        Queue::fake();
        $user = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $this->actingAs($user);
        $old = $this->photo('0000000000000000');
        app(PhotoSimilarityService::class)->generateCandidates($old);
        $new = $this->photo('0000000000000001');
        Livewire::test(ManagePhotoDuplicates::class)->callAction('groups', ['scan_mode' => 'incremental']);
        $run = PhotoGovernanceRun::sole();
        $this->assertSame([$new->id], $run->photo_ids);
        $this->assertSame(1, $run->total_count);
        $run->update(['status' => 'done', 'failures' => [['photo_id' => $new->id]]]);
        Livewire::test(ManagePhotoDuplicates::class)->callAction('groups', ['scan_mode' => 'retry']);
        $retry = PhotoGovernanceRun::latest('id')->first();
        $this->assertSame([$new->id], $retry->photo_ids);
        $retry->update(['status' => 'done']);
        Livewire::test(ManagePhotoDuplicates::class)->callAction('groups', ['scan_mode' => 'full']);
        $this->assertSame([$old->id, $new->id], PhotoGovernanceRun::latest('id')->first()->photo_ids);
    }

    public function test_file_replacement_invalidates_checks_but_title_changes_do_not(): void
    {
        $photo = $this->photo('0000000000000000');
        app(PhotoSimilarityService::class)->generateCandidates($photo);
        $photo->update(['title' => '修改标题']);
        $this->assertNotNull($photo->analysisResult()->first()->duplicate_checked_at);
        $photo->update(['original_key' => 'replacement.jpg']);
        $result = $photo->analysisResult()->first();
        $this->assertNull($result->duplicate_checked_at);
        $this->assertNull($result->perceptual_hash);
    }
}
