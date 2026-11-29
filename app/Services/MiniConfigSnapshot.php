<?php

namespace App\Services;

class MiniConfigSnapshot
{
    public static function restore(object $row): array
    {
        try {
            if ((int) $row->schema_version !== 1) throw new \RuntimeException('不兼容结构');
            $data = json_decode($row->payload, true, flags: JSON_THROW_ON_ERROR);
            if (! is_array($data)) throw new \RuntimeException('配置无效');
            return $data;
        } catch (\Throwable) {
            throw \Illuminate\Validation\ValidationException::withMessages(['data'=>'此历史快照已损坏或结构不兼容，未覆盖草稿或发布版。']);
        }
    }

    /** 后台可修复坏草稿；不把坏数据或未来字段直接交给表单。 */
    public static function draft(?string $payload, array $defaults, callable $validate): array
    {
        if (! $payload) return $defaults;
        try {
            $data = json_decode($payload, true, flags: JSON_THROW_ON_ERROR);
            if (! is_array($data)) return $defaults;
            return $validate(array_intersect_key($data, $defaults));
        } catch (\Throwable) { return $defaults; }
    }
}
