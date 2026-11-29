<?php

namespace Tests\Feature;

use App\Services\MiniAvatarSafety;
use App\Services\StorageSettings;
use Illuminate\Http\UploadedFile;
use Mockery;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

class MiniAvatarSafetyTest extends \Tests\TestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_avatar_inspection_requires_https_and_accepts_only_confirmed_safe_result(): void
    {
        $this->mock(StorageSettings::class)->shouldReceive('credentials')->once()->andReturn([
            'datawanxiang_enabled' => true, 'secret_id' => 'test-id', 'secret_key' => 'test-key',
            'bucket' => 'test-1250000000', 'region' => 'ap-shanghai',
        ]);
        $file = UploadedFile::fake()->image('avatar.png', 128, 128);
        $client = Mockery::mock('overload:Qcloud\\Cos\\Client');
        $client->shouldReceive('__construct')->once()->with(Mockery::on(fn (array $config) => ($config['scheme'] ?? '') === 'https'));
        $client->shouldReceive('detectImages')->once()->with(Mockery::on(fn (array $input) =>
            $input['Inputs'][0]['Content'] === base64_encode($file->getContent()) && $input['Conf']['Async'] === 0
        ))->andReturn(['JobsDetail' => [['State' => 'Success', 'Result' => 0]]]);

        app(MiniAvatarSafety::class)->inspect($file);
    }
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_dedicated_avatar_config_works_without_reading_or_changing_web_storage(): void
    {
        config(['services.wechat_mini.avatar_safety' => ['enabled' => true, 'secret_id' => 'mini-id', 'secret_key' => 'mini-key', 'bucket' => 'mini-1250000000', 'region' => 'ap-shanghai']]);
        $this->mock(StorageSettings::class)->shouldNotReceive('credentials');
        $client = Mockery::mock('overload:Qcloud\\Cos\\Client');
        $client->shouldReceive('__construct')->once()->with(Mockery::on(fn (array $c) => $c['scheme'] === 'https' && $c['credentials']['secretId'] === 'mini-id'));
        $client->shouldReceive('detectImages')->once()->with(Mockery::on(fn (array $i) => $i['Bucket'] === 'mini-1250000000'))->andReturn(['JobsDetail' => [['State' => 'Success', 'Result' => 0]]]);
        app(MiniAvatarSafety::class)->inspect(UploadedFile::fake()->image('avatar.png', 128, 128));
    }

    public function test_incomplete_dedicated_config_never_falls_back_to_web_credentials(): void
    {
        config(['services.wechat_mini.avatar_safety' => ['enabled' => true, 'secret_id' => '', 'secret_key' => '', 'bucket' => '', 'region' => '']]);
        $this->mock(StorageSettings::class)->shouldNotReceive('credentials');
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $this->expectExceptionMessage('头像内容检查服务尚未就绪');
        app(MiniAvatarSafety::class)->inspect(UploadedFile::fake()->image('avatar.png', 128, 128));
    }
}
