<?php

/*
==New BSD License==

Copyright (c) 2012, Colin Mollenhour
All rights reserved.

Redistribution and use in source and binary forms, with or without
modification, are permitted provided that the following conditions are met:

    * Redistributions of source code must retain the above copyright
      notice, this list of conditions and the following disclaimer.
    * Redistributions in binary form must reproduce the above copyright
      notice, this list of conditions and the following disclaimer in the
      documentation and/or other materials provided with the distribution.
    * The name of Colin Mollenhour may not be used to endorse or promote products
      derived from this software without specific prior written permission.

THIS SOFTWARE IS PROVIDED BY THE COPYRIGHT HOLDERS AND CONTRIBUTORS "AS IS" AND
ANY EXPRESS OR IMPLIED WARRANTIES, INCLUDING, BUT NOT LIMITED TO, THE IMPLIED
WARRANTIES OF MERCHANTABILITY AND FITNESS FOR A PARTICULAR PURPOSE ARE
DISCLAIMED. IN NO EVENT SHALL THE COPYRIGHT HOLDER BE LIABLE FOR ANY
DIRECT, INDIRECT, INCIDENTAL, SPECIAL, EXEMPLARY, OR CONSEQUENTIAL DAMAGES
(INCLUDING, BUT NOT LIMITED TO, PROCUREMENT OF SUBSTITUTE GOODS OR SERVICES;
LOSS OF USE, DATA, OR PROFITS; OR BUSINESS INTERRUPTION) HOWEVER CAUSED AND
ON ANY THEORY OF LIABILITY, WHETHER IN CONTRACT, STRICT LIABILITY, OR TORT
(INCLUDING NEGLIGENCE OR OTHERWISE) ARISING IN ANY WAY OUT OF THE USE OF THIS
SOFTWARE, EVEN IF ADVISED OF THE POSSIBILITY OF SUCH DAMAGE.
 */

require_once 'vendor/autoload.php';
require_once 'CommonExtendedBackendTest.php';

/**
 * @copyright  Copyright (c) 2012 Colin Mollenhour (http://colin.mollenhour.com)
 * @license    http://framework.zend.com/license/new-bsd     New BSD License
 */
class RedisBackendTest extends CommonExtendedBackendTest
{
    public const LUA_MAX_C_STACK = 1000;

    protected $forceStandalone = false;

    protected $useLua = true;

    protected $autoExpireLifetime = 0;

    protected $autoExpireRefreshOnLoad = 0;

    public function __construct($name = null, array $data = array(), $dataName = '')
    {
        parent::__construct('Cm_Cache_Backend_Redis', $data, $dataName);
    }

    protected function getBackendOptions(): array
    {
        return array(
            'server' => getenv('REDIS_SERVER') ?: 'localhost',
            'port'   => getenv('REDIS_PORT') ?: '6379',
            'database' => '1',
            'notMatchingTags' => true,
            'force_standalone' => $this->forceStandalone,
            'compress_threshold' => 100,
            'compression_lib' => 'gzip',
            'use_lua' => $this->useLua,
            'lua_max_c_stack' => self::LUA_MAX_C_STACK,
            'auto_expire_lifetime' => $this->autoExpireLifetime,
            'auto_expire_refresh_on_load' => $this->autoExpireRefreshOnLoad,
        );
    }

    public function setUp($noTag = false): void
    {
        $this->_instance = new Cm_Cache_Backend_Redis($this->getBackendOptions());
        $this->_instance->clean();
        $this->_instance->___scriptFlush();
        parent::setUp($noTag);
    }

    public function tearDown(): void
    {
        parent::tearDown();
        unset($this->_instance);
    }

    public function testGetWithAnExpiredCacheId(): void
    {
        $this->markTestSkipped('Getting expired data is unsupported by Redis');
    }

    public function testCompression(): void
    {
        $longString = str_repeat(md5('asd')."\r\n", 50);
        $this->assertTrue($this->_instance->save($longString, 'long', array('long')));
        $this->assertTrue($this->_instance->load('long') == $longString);
    }

    public function testLargePayloadLoop()
    {
        if (getenv('PERFORMANCE')) {
            $longString = file_get_contents(__FILE__);
            $tags = ['one','two','three','four','five','six','seven','eight','nine','ten'];
            for ($i = 0; $i < 1000; $i++) {
                $this->_instance->save($longString, $tags[$i % 10], $tags);
            }
            $this->assertTrue(true);
        } else {
            $this->markTestSkipped('Skipping large payload test');
        }
    }

    public function testExpiredCleanup(): void
    {
        $this->assertTrue($this->_instance->clean());
        $this->assertTrue($this->_instance->save('BLAH', 'foo', array('TAG1', 'TAG2'), 1));
        $this->assertTrue($this->_instance->save('BLAH', 'bar', array('TAG1', 'TAG3'), 1));
        $ids = $this->_instance->getIdsMatchingAnyTags(array('TAG1','TAG2','TAG3'));
        sort($ids);
        $this->assertEquals(array('bar','foo'), $ids);

        // sleep(2);
        $this->_instance->___expire('foo');
        $this->_instance->___expire('bar');

        $this->_instance->clean(Zend_Cache::CLEANING_MODE_OLD);
        $this->assertEquals(array(), $this->_instance->getIdsMatchingAnyTags(array('TAG1','TAG2','TAG3')));
        $this->assertEquals(array(), $this->_instance->getTags());
    }

    /**
            $this->_instance->save('bar : data to cache', 'bar', array('tag3', 'tag4'));
            $this->_instance->save('bar2 : data to cache', 'bar2', array('tag3', 'tag1'));
            $this->_instance->save('bar3 : data to cache', 'bar3', array('tag2', 'tag3'));
     */
    public function testGetIdsMatchingAnyTags(): void
    {
        $res = $this->_instance->getIdsMatchingAnyTags(array('tag999'));
        $this->assertCount(0, $res);
    }

    public function testGetIdsMatchingAnyTags2(): void
    {
        $res = $this->_instance->getIdsMatchingAnyTags(array('tag1', 'tag999'));
        $this->assertCount(1, $res);
        $this->assertTrue(in_array('bar2', $res));
    }

    public function testGetIdsMatchingAnyTags3(): void
    {
        $res = $this->_instance->getIdsMatchingAnyTags(array('tag3', 'tag999'));
        $this->assertCount(3, $res);
        $this->assertTrue(in_array('bar', $res));
        $this->assertTrue(in_array('bar2', $res));
        $this->assertTrue(in_array('bar3', $res));
    }

    public function testGetIdsMatchingAnyTags4(): void
    {
        $res = $this->_instance->getIdsMatchingAnyTags(array('tag1', 'tag4'));
        $this->assertCount(2, $res);
        $this->assertTrue(in_array('bar', $res));
        $this->assertTrue(in_array('bar2', $res));
    }

    public function testCleanMatchingTagsAcrossScanPages(): void
    {
        $options = array('gc_scan_count' => 5, 'remove_chunk_size' => 3) + $this->getBackendOptions();
        $backend = new Cm_Cache_Backend_Redis($options);
        for ($i = 0; $i < 40; $i++) {
            $tags = array('common', 'other');
            $tags[] = $i % 2 === 0 ? 'matching' : 'different';
            $backend->save('value', 'scan_match_' . $i, $tags);
        }

        $backend->save('value', 'missing_other_tag', array('common', 'matching'));
        $this->assertTrue($backend->clean(Zend_Cache::CLEANING_MODE_MATCHING_TAG, array('common', 'other', 'matching')));
        $this->assertTrue($backend->clean(Zend_Cache::CLEANING_MODE_MATCHING_TAG, array('common', 'unknown')));
        for ($i = 0; $i < 40; $i++) {
            $id = 'scan_match_' . $i;
            $this->assertSame($i % 2 === 0 ? false : 'value', $backend->load($id));
        }
        $this->assertSame('value', $backend->load('missing_other_tag'));
    }

    public function testCleanModeMatchingAnyTags(): void
    {
        $this->_instance->clean(Zend_Cache::CLEANING_MODE_MATCHING_ANY_TAG, array('tag999'));
        $this->assertTrue(!!$this->_instance->load('bar'));
        $this->assertTrue(!!$this->_instance->load('bar2'));
        $this->assertTrue(!!$this->_instance->load('bar3'));
    }

    public function testCleanModeMatchingAnyTags2(): void
    {
        $this->_instance->clean(Zend_Cache::CLEANING_MODE_MATCHING_ANY_TAG, array('tag1', 'tag999'));
        $this->assertTrue(!!$this->_instance->load('bar'));
        $this->assertFalse(!!$this->_instance->load('bar2'));
        $this->assertTrue(!!$this->_instance->load('bar3'));
    }

    public function testCleanModeMatchingAnyTags3(): void
    {
        $this->_instance->clean(Zend_Cache::CLEANING_MODE_MATCHING_ANY_TAG, array('tag3', 'tag999'));
        $this->assertFalse(!!$this->_instance->load('bar'));
        $this->assertFalse(!!$this->_instance->load('bar2'));
        $this->assertFalse(!!$this->_instance->load('bar3'));
    }

    public function testCleanModeMatchingAnyTags4(): void
    {
        $this->_instance->clean(Zend_Cache::CLEANING_MODE_MATCHING_ANY_TAG, array('tag1', 'tag4'));
        $this->assertFalse(!!$this->_instance->load('bar'));
        $this->assertFalse(!!$this->_instance->load('bar2'));
        $this->assertTrue(!!$this->_instance->load('bar3'));
    }

    public function testCleanModeMatchingAnyTags5(): void
    {
        $tags = array('tag1', 'tag4');
        for ($i = 0; $i < self::LUA_MAX_C_STACK * 5; $i++) {
            $this->_instance->save('foo', 'foo'.$i, $tags);
        }
        $this->assertGreaterThan(self::LUA_MAX_C_STACK, count($this->_instance->getIdsMatchingAnyTags($tags)));
        $this->_instance->clean(Zend_Cache::CLEANING_MODE_MATCHING_ANY_TAG, $tags);
        $this->assertCount(0, $this->_instance->getIdsMatchingAnyTags($tags));
    }

    public function testCleanModeMatchingAnyTags6(): void
    {
        $tags = array();
        for ($i = 0; $i < self::LUA_MAX_C_STACK * 5; $i++) {
            $tags[] = 'baz'.$i;
        }
        $this->_instance->save('foo', 'foo', $tags);
        $_tags = array(end($tags));
        $this->assertCount(1, $this->_instance->getIdsMatchingAnyTags($_tags));
        $this->_instance->clean(Zend_Cache::CLEANING_MODE_MATCHING_ANY_TAG, $_tags);
        $this->assertCount(0, $this->_instance->getIdsMatchingAnyTags($_tags));
    }

    /**
     * With use_lua the records are removed lua_max_c_stack ids at a time, and the tags are processed
     * lua_max_c_stack at a time. Neither number divides evenly here.
     */
    public function testCleanModeMatchingAnyTagsInBatches(): void
    {
        $options = $this->getBackendOptions();
        $options['lua_max_c_stack'] = 4;
        $instance = new Cm_Cache_Backend_Redis($options);

        $tags = array();
        $ids = array();
        for ($t = 0; $t < 6; $t++) {
            $tags[] = 'batch'.$t;
            for ($i = 0; $i < 7; $i++) {
                $ids[] = "batch{$t}_{$i}";
                $this->assertTrue($instance->save('foo', "batch{$t}_{$i}", array('batch'.$t, 'batch_kept')));
            }
        }
        $this->assertTrue($instance->save('foo', 'batch_other', array('batch_kept')));
        $this->assertCount(42, $instance->getIdsMatchingAnyTags($tags));

        $this->assertTrue($instance->clean(Zend_Cache::CLEANING_MODE_MATCHING_ANY_TAG, $tags));
        foreach ($ids as $id) {
            $this->assertFalse($instance->load($id), "$id is still stored");
        }
        $this->assertCount(0, array_intersect($ids, $instance->getIds()));
        $this->assertCount(0, array_intersect($tags, $instance->getTags()));
        $this->assertEquals('foo', $instance->load('batch_other'));
        $this->assertContains('batch_other', $instance->getIds());
        $this->assertContains('batch_kept', $instance->getTags());

        // A single tag takes another path in the script
        $this->assertTrue($instance->clean(Zend_Cache::CLEANING_MODE_MATCHING_ANY_TAG, array('batch_kept')));
        $this->assertFalse($instance->load('batch_other'));
        $this->assertNotContains('batch_other', $instance->getIds());
    }

    /**
     * A matchingAnyTag clean that matches more ids than remove_chunk_size commits one transaction
     * per chunk. Without Lua this used to throw "A pipeline is already in use" in standalone mode
     * and left the connection stuck in pipeline mode, so every later command failed as well.
     */
    public function testCleanModeMatchingAnyTagsMoreIdsThanRemoveChunkSize(): void
    {
        $options = $this->getBackendOptions();
        $options['remove_chunk_size'] = 10;
        $instance = new Cm_Cache_Backend_Redis($options);

        $tags = array('chunked');
        for ($i = 0; $i < 25; $i++) {
            $this->assertTrue($instance->save('foo', 'chunked'.$i, $tags));
        }
        $this->assertCount(25, $instance->getIdsMatchingAnyTags($tags));

        $this->assertTrue($instance->clean(Zend_Cache::CLEANING_MODE_MATCHING_ANY_TAG, $tags));
        $this->assertCount(0, $instance->getIdsMatchingAnyTags($tags));
        $this->assertFalse($instance->load('chunked0'));
        $this->assertFalse($instance->load('chunked24'));
        $this->assertNotContains('chunked', $instance->getTags());
        $this->assertTrue(!!$instance->load('bar'));

        // The connection must still be usable after the multi-chunk clean.
        $this->assertTrue($instance->save('bar', 'after', array('after')));
        $this->assertEquals('bar', $instance->load('after'));
        $this->assertTrue($instance->clean(Zend_Cache::CLEANING_MODE_MATCHING_ANY_TAG, array('after')));
        $this->assertFalse($instance->load('after'));
    }

    public function testScriptsCaching(): void
    {
        $this->_instance->___scriptFlush();
        $this->assertEquals([], $this->_instance->___checkScriptsExist());

        $this->_instance->save('foo', 'bar', ['x','y']);
        $this->assertEquals(['save'], $this->_instance->___checkScriptsExist());

        $this->_instance->___scriptFlush();
        $this->_instance->clean(Zend_Cache::CLEANING_MODE_OLD);
        // The iterative GC loads the safeDeleteTagKey script, and the forgetEmptyTag script because saving 'bar'
        // with other tags above took the only id out of tag4
        $this->assertEquals(['safeDeleteTagKey', 'forgetEmptyTag'], $this->_instance->___checkScriptsExist());

        $this->_instance->___scriptFlush();
        $this->_instance->clean(Zend_Cache::CLEANING_MODE_MATCHING_ANY_TAG, ['x']);
        $this->assertEquals(['clean'], $this->_instance->___checkScriptsExist());
    }

    public function testSafeLoad(): void
    {
        $this->_instance->setDirectives(['safe_load' => true]);
        $this->assertTrue(true);
    }

    /**
     * Test saving with mixed array keys (both numeric and string keys)
     * This reproduces the issue where Magento passes tags like:
     * ["0" => "40d_CONFIG", "1" => "40d_MAGE", "EAV" => "40d_EAV"]
     */
    public function testSaveWithMixedArrayKeys(): void
    {
        // Clean up first
        $this->assertTrue($this->_instance->clean());

        // Create a mixed array with both numeric and string keys
        // This simulates what Magento does in some cases
        $mixedTags = [
            0 => 'TAG_CONFIG',
            1 => 'TAG_MAGE',
            'EAV' => 'TAG_EAV'
        ];

        $id = 'test_mixed_tags';
        $data = 'test data with mixed tags';

        // Save should work without corrupting arguments
        $this->assertTrue($this->_instance->save($data, $id, $mixedTags));

        // Load should return the correct data
        $loaded = $this->_instance->load($id);
        $this->assertEquals($data, $loaded);

        // All tags should be properly saved and retrievable
        $ids = $this->_instance->getIdsMatchingAnyTags(['TAG_CONFIG']);
        $this->assertContains($id, $ids);

        $ids = $this->_instance->getIdsMatchingAnyTags(['TAG_MAGE']);
        $this->assertContains($id, $ids);

        $ids = $this->_instance->getIdsMatchingAnyTags(['TAG_EAV']);
        $this->assertContains($id, $ids);
    }

    /**
     * Test that all Lua script SHA1 hashes match their script contents.
     * This ensures that if a script is modified, the corresponding SHA1 constant is updated.
     * This test makes it IMPOSSIBLE to pass tests with incorrect hashes.
     */
    public function testLuaScriptHashesAreCorrect(): void
    {
        // Test LUA_SAVE_SH1
        $expectedSaveSha1 = sha1(Cm_Cache_Backend_Redis::LUA_SAVE_SCRIPT);
        $this->assertEquals(
            $expectedSaveSha1,
            Cm_Cache_Backend_Redis::LUA_SAVE_SH1,
            "LUA_SAVE_SH1 hash does not match the LUA_SAVE_SCRIPT content. " .
            "Expected: {$expectedSaveSha1}, Got: " . Cm_Cache_Backend_Redis::LUA_SAVE_SH1
        );

        // Test LUA_CLEAN_SH1
        $expectedCleanSha1 = sha1(Cm_Cache_Backend_Redis::LUA_CLEAN_SCRIPT);
        $this->assertEquals(
            $expectedCleanSha1,
            Cm_Cache_Backend_Redis::LUA_CLEAN_SH1,
            "LUA_CLEAN_SH1 hash does not match the LUA_CLEAN_SCRIPT content. " .
            "Expected: {$expectedCleanSha1}, Got: " . Cm_Cache_Backend_Redis::LUA_CLEAN_SH1
        );

        // Test LUA_SAFE_DELETE_TAG_KEY_SH1
        $expectedSafeDeleteSha1 = sha1(Cm_Cache_Backend_Redis::LUA_SAFE_DELETE_TAG_KEY_SCRIPT);
        $this->assertEquals(
            $expectedSafeDeleteSha1,
            Cm_Cache_Backend_Redis::LUA_SAFE_DELETE_TAG_KEY_SH1,
            "LUA_SAFE_DELETE_TAG_KEY_SH1 hash does not match the LUA_SAFE_DELETE_TAG_KEY_SCRIPT content. " .
            "Expected: {$expectedSafeDeleteSha1}, Got: " . Cm_Cache_Backend_Redis::LUA_SAFE_DELETE_TAG_KEY_SH1
        );

        $this->assertEquals(
            sha1(Cm_Cache_Backend_Redis::LUA_FORGET_EMPTY_TAG_SCRIPT),
            Cm_Cache_Backend_Redis::LUA_FORGET_EMPTY_TAG_SH1,
            "LUA_FORGET_EMPTY_TAG_SH1 hash does not match the LUA_FORGET_EMPTY_TAG_SCRIPT content."
        );
    }

    /**
     * The garbage collection used to delete the id set of a tag when all ids it had found in it were expired.
     * An id that a save added to the tag in the meantime was lost with it, so cleaning by that tag left its record.
     */
    public function testGarbageCollectionKeepsIdsAddedToTagWhileCollecting(): void
    {
        $collector = new class ($this->getBackendOptions()) extends Cm_Cache_Backend_Redis {
            /** @var Cm_Cache_Backend_Redis|null */
            public $saver;

            // Called for the expired id, after the ids of the tag were scanned and before the tag is dealt with
            protected function _removeExpiredIdsFromTag($tagKey, array $ids)
            {
                if ($this->saver && $tagKey === self::PREFIX_TAG_IDS . 'gc_race_tag') {
                    $this->saver->save('new', 'gc_new', array('gc_race_tag'));
                    $this->saver = null;
                }
                parent::_removeExpiredIdsFromTag($tagKey, $ids);
            }
        };
        $collector->saver = new Cm_Cache_Backend_Redis($this->getBackendOptions());

        $this->_instance->save('old', 'gc_old', array('gc_race_tag'));
        $this->_instance->___expire('gc_old');
        $this->assertTrue($collector->clean(Zend_Cache::CLEANING_MODE_OLD));
        $this->assertNull($collector->saver);

        $this->assertEquals('new', $this->_instance->load('gc_new'));
        $this->assertEquals(array('gc_new'), $this->_instance->getIdsMatchingTags(array('gc_race_tag')));
        $this->assertContains('gc_race_tag', $this->_instance->getTags());
        $this->_instance->clean(Zend_Cache::CLEANING_MODE_MATCHING_ANY_TAG, array('gc_race_tag'));
        $this->assertFalse($this->_instance->load('gc_new'));

        // A tag that really has no ids left is still forgotten
        $this->_instance->save('old', 'gc_old', array('gc_empty_tag'));
        $this->_instance->___expire('gc_old');
        $this->assertContains('gc_empty_tag', $this->_instance->getTags());
        $this->_instance->clean(Zend_Cache::CLEANING_MODE_OLD);
        $this->assertNotContains('gc_empty_tag', $this->_instance->getTags());
    }
}
