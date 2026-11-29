<?php

namespace App\Filament\Resources\UserLoginHistories\Pages;

use App\Filament\Resources\UserLoginHistories\UserLoginHistoryResource;
use Filament\Resources\Pages\ManageRecords;

class ManageUserLoginHistories extends ManageRecords
{
    protected static string $resource = UserLoginHistoryResource::class;

    public function getSubheading(): string
    {
        return '每条记录代表一次登录事件，不代表一个独立账号；同一账号可同时出现网站、小程序和后台登录。历史未记录的渠道不补填为网站。';
    }
}
