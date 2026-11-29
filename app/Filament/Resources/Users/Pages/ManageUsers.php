<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use Filament\Resources\Pages\ManageRecords;

class ManageUsers extends ManageRecords
{
    protected static string $resource = UserResource::class;

    public function getSubheading(): string
    {
        return '注册来源只表示账号最初创建的渠道，不代表当前登录端。绑定小程序沿用同一账号，不新增用户；历史来源未记录时保留未知。';
    }
}
