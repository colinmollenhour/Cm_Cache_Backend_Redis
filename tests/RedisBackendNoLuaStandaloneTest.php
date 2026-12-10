<?php

require_once 'vendor/autoload.php';
require_once 'RedisBackendNoLuaTest.php';

/**
 * Non-Lua code paths with the pure-PHP (standalone) Credis client, i.e. without the phpredis extension.
 */
class RedisBackendNoLuaStandaloneTest extends RedisBackendNoLuaTest
{
    protected $forceStandalone = true;

    public function testSaveFailsWhenRedisRejectsTheTransaction(): void
    {
        $redis = $this->createMock(Credis_Client::class);
        $redis->method('__call')->willReturnCallback(static function ($command) use ($redis) {
            switch (strtolower($command)) {
                case 'hget':
                    return false;
                case 'exec':
                    return array();
                default:
                    return $redis;
            }
        });

        $backend = new class ($redis) extends Cm_Cache_Backend_Redis {
            public function __construct(Credis_Client $redis)
            {
                $this->_redis = $redis;
                $this->_useLua = false;
            }
        };

        $this->expectException(CredisException::class);
        $this->expectExceptionMessage('Could not set cache key rejected');
        $backend->save('payload', 'rejected', array('tag'));
    }
}
