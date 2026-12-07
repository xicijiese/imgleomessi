<?php

namespace App\Services;

use App\Models\Photo;
use App\Models\PhotoAnalysisResult;
use App\Models\PhotoSimilarityCandidate;
use App\Models\User;
use Illuminate\Database\DetectsConcurrencyErrors;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class PhotoSimilarityService
{
    use DetectsConcurrencyErrors;

    public const DISTANCE_THRESHOLD = 12;

    public const DUPLICATE_VERSION = 1;

    public function __construct(private readonly PhotoStorage $storage) {}

    public function generateCandidates(Photo $photo): int
    {
        $perceptualHash = $photo->analysisResult?->perceptual_hash;
        if (! preg_match('/^[a-f0-9]{16}$/i', (string) $perceptualHash)) {
            $perceptualHash = $this->updatePerceptualHash($photo);
        }

        // 锁冲突时回滚本张图片的匹配写入，再短暂退避重试；不重复读取原图。
        return retry(3, fn () => DB::transaction(fn () => $this->saveCandidates($photo, $perceptualHash)),
            fn (int $attempt) => $attempt === 1 ? 100 : 300,
            fn (Throwable $exception) => $this->causedByConcurrencyError($exception));
    }

    private function saveCandidates(Photo $photo, string $perceptualHash): int
    {

        // 仅载入本图已有关系；不相似且无旧关系的配对不写数据库。
        $existing = PhotoSimilarityCandidate::query()
            ->where(fn ($q) => $q->where('photo_id', $photo->id)->orWhere('candidate_photo_id', $photo->id))
            ->get()->keyBy(fn ($row) => $row->photo_id === $photo->id ? $row->candidate_photo_id : $row->photo_id);
        $count = 0;
        $batch = [];
        $deleteIds = [];
        $results = PhotoAnalysisResult::query()->where('photo_id', '!=', $photo->id)
            ->whereNotNull('perceptual_hash')->select(['id', 'photo_id', 'perceptual_hash'])->lazyById(500);
        foreach ($results as $result) {
            if (! preg_match('/^[a-f0-9]{16}$/i', (string) $result->perceptual_hash)) {
                continue;
            }
            $distance = $this->hammingDistance($perceptualHash, $result->perceptual_hash);
            $old = $existing->get($result->photo_id);
            if ($distance > self::DISTANCE_THRESHOLD && ! $old) {
                continue;
            }
            if ($distance > self::DISTANCE_THRESHOLD && $old->status === 'pending_review') {
                $deleteIds[] = $old->id;

                continue;
            }
            $batch[] = [
                'photo_id' => min($photo->id, $result->photo_id), 'candidate_photo_id' => max($photo->id, $result->photo_id),
                'distance' => $distance, 'similarity_score' => round((64 - $distance) / 64 * 100, 2),
                'status' => $old?->status ?? 'pending_review',
                'created_at' => $old?->created_at ?? now(), 'updated_at' => now(),
            ];
            if ($distance <= self::DISTANCE_THRESHOLD) {
                $count++;
            }
            if (count($batch) >= 500) {
                PhotoSimilarityCandidate::upsert($batch, ['photo_id', 'candidate_photo_id'], ['distance', 'similarity_score', 'updated_at']);
                $batch = [];
            }
        }
        if ($batch) {
            PhotoSimilarityCandidate::upsert($batch, ['photo_id', 'candidate_photo_id'], ['distance', 'similarity_score', 'updated_at']);
        }
        foreach (array_chunk($deleteIds, 500) as $ids) {
            PhotoSimilarityCandidate::whereIn('id', $ids)->where('status', 'pending_review')->delete();
        }
        PhotoAnalysisResult::where('photo_id', $photo->id)->where('perceptual_hash', $perceptualHash)
            ->where('sha256_hash', $photo->analysisResult?->sha256_hash)
            ->update(['duplicate_checked_at' => now(), 'duplicate_version' => self::DUPLICATE_VERSION]);

        return $count;
    }

    public function review(
        PhotoSimilarityCandidate $candidate,
        string $status,
        ?User $reviewer = null,
    ): PhotoSimilarityCandidate {
        if (! array_key_exists($status, PhotoSimilarityCandidate::STATUSES)) {
            throw new RuntimeException('未知相似候选处理状态：'.$status);
        }

        $candidate->update([
            'status' => $status,
            'reviewed_by' => $reviewer?->id,
            'reviewed_at' => now(),
        ]);

        app(PhotoSimilarityGovernance::class)->rebuildGroups();

        return $candidate->refresh();
    }

    public function updatePerceptualHash(Photo $photo): string
    {
        if (blank($photo->original_key)) {
            throw new RuntimeException('图片缺少原图存储 Key。');
        }

        $storage = $this->storage->diskForKey($photo->original_key);

        if (! $storage->exists($photo->original_key)) {
            throw new RuntimeException('原图文件不存在：'.$photo->original_key);
        }

        $contents = $storage->get($photo->original_key);
        $hash = $this->hashForContents($contents);

        PhotoAnalysisResult::query()->updateOrCreate(
            ['photo_id' => $photo->id],
            [
                'perceptual_hash' => $hash,
                'error_message' => null,
                'processed_at' => now(),
            ],
        );

        return $hash;
    }

    public function hashForContents(string $contents): string
    {
        if (! function_exists('imagecreatefromstring')) {
            throw new RuntimeException('当前 PHP 未启用 GD，无法生成相似图特征。');
        }

        $source = @imagecreatefromstring($contents);

        if ($source === false) {
            throw new RuntimeException('无法读取图片内容，无法生成相似图特征。');
        }

        $resized = imagecreatetruecolor(9, 8);
        imagecopyresampled($resized, $source, 0, 0, 0, 0, 9, 8, imagesx($source), imagesy($source));

        $bits = '';

        for ($y = 0; $y < 8; $y++) {
            for ($x = 0; $x < 8; $x++) {
                $left = $this->luminance(imagecolorat($resized, $x, $y));
                $right = $this->luminance(imagecolorat($resized, $x + 1, $y));
                $bits .= $left > $right ? '1' : '0';
            }
        }

        imagedestroy($resized);
        imagedestroy($source);

        $hash = '';

        for ($offset = 0; $offset < 64; $offset += 4) {
            $hash .= dechex(bindec(substr($bits, $offset, 4)));
        }

        return $hash;
    }

    private function luminance(int $rgb): int
    {
        $red = ($rgb >> 16) & 0xFF;
        $green = ($rgb >> 8) & 0xFF;
        $blue = $rgb & 0xFF;

        return (int) round(($red * 299 + $green * 587 + $blue * 114) / 1000);
    }

    public function hammingDistance(string $left, string $right): int
    {
        $leftBinary = hex2bin($left);
        $rightBinary = hex2bin($right);

        if ($leftBinary === false || $rightBinary === false || strlen($leftBinary) !== strlen($rightBinary)) {
            throw new RuntimeException('相似图特征格式无效。');
        }

        $distance = 0;

        for ($index = 0; $index < strlen($leftBinary); $index++) {
            $value = ord($leftBinary[$index]) ^ ord($rightBinary[$index]);

            while ($value > 0) {
                $distance += $value & 1;
                $value >>= 1;
            }
        }

        return $distance;
    }
}
