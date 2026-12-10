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

        $backend = new class ($redis, $this->getBackendOptions()) extends Cm_Cache_Backend_Redis {
            public function __construct(Credis_Client $redis, array $options)
            {
                parent::__construct($options);
                $this->_redis = $redis;
            }
        };

        $this->expectException(CredisException::class);
        $this->expectExceptionMessage('Could not set cache key rejected');
        $backend->save('payload', 'rejected', array('tag'));
    }
}
