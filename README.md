This `Zend_Cache` backend allows you to use a Redis server as a central cache storage. Tags are fully supported
without the use of `TwoLevels` cache. Use a standalone Redis primary or a primary with optional read replicas.
Works with any Zend Framework project including all versions of Magento!

# FEATURES

 - Can take advantage of the [phpredis PECL extension](https://github.com/phpredis/phpredis) for best performance if it is installed.
 - Falls back to standalone PHP if phpredis isn't available using the [Credis](https://github.com/colinmollenhour/credis) library.
 - Tagging is fully supported, implemented using the Redis "set" and "hash" data types for efficient tag management.
 - Key expiration is handled automatically by Redis.
 - Supports unix socket connection for even better performance on a single machine.
 - Supports configurable compression for memory savings. Can choose between gzip, lzf, l4z, snappy and zstd and can change configuration without flushing cache.
 - Uses transactions to prevent race conditions between saves, cleans or removes causing unexpected results.
 - Supports a configurable "auto expiry lifetime" which, if set, will be used as the TTL when the key otherwise wouldn't expire. In combination with "auto expiry refresh on load" offers a more sane cache management strategy for Magento's `Enterprise_PageCache` module.
 - Supports reading from slaves, can be overridden at run time by setting the 'safe_load' directive.
 - Can read connection info from Redis Sentinel for automatic failovers.
 - __Unit tested!__

# REQUIREMENTS

This backend uses the [Credis](https://github.com/colinmollenhour/credis) library.
Optionally, but for improved performance, you can install [phpredis](https://github.com/phpredis/phpredis) which is a compiled extension and available via pecl and many official packages.

# INSTALLATION

Add the package as a dependency to your project with Composer.

```shell
composer require colinmollenhour/cache-backend-redis
```

### modman

For a legacy Magento installation managed with [modman](https://github.com/colinmollenhour/modman), run:

```shell
modman clone https://github.com/colinmollenhour/Cm_Cache_Backend_Redis
```

The modman mapping deploys the bundled Credis Git submodule to Magento's `lib/Credis`. If the
submodule directory in the checkout is empty, run the following from the module checkout, then
redeploy the module with modman.

```shell
git submodule update --init --recursive
```

For Composer installations, `colinmollenhour/credis` is installed as a package dependency and
loaded through Composer's autoloader. Use the Composer instructions above for that workflow.

# CONFIGURATION

These examples assume you are using Magento, but the configuration can just be passed to the constructor as a PHP
array with the same key names as seen in the examples.

Edit `app/etc/local.xml` to configure:

        <!-- This is a child node of config/global -->
        <cache>
          <backend>Cm_Cache_Backend_Redis</backend>
          <backend_options>
            <server>127.0.0.1</server> <!-- or absolute path to unix socket -->
            <port>6379</port>
            <persistent></persistent> <!-- Specify unique string to enable persistent connections. E.g.: sess-db0; bugs with phpredis and php-fpm are known: https://github.com/nicolasff/phpredis/issues/70 -->
            <database>0</database> <!-- Redis database number; protection against accidental data loss is improved by not sharing databases -->
            <password></password> <!-- Specify if your Redis server requires authentication -->
            <force_standalone>0</force_standalone>  <!-- 0 for phpredis, 1 for standalone PHP -->
            <connect_retries>1</connect_retries>    <!-- Reduces errors due to random connection failures; a value of 1 will not retry after the first failure -->
            <read_timeout>10</read_timeout>         <!-- Set read timeout duration; phpredis does not currently support setting read timeouts -->
            <automatic_cleaning_factor>0</automatic_cleaning_factor> <!-- Disabled by default -->
            <compress_data>1</compress_data>  <!-- 0-9 for compression level, recommended: 0 or 1 -->
            <compress_tags>1</compress_tags>  <!-- 0-9 for compression level, recommended: 0 or 1 -->
            <compress_threshold>20480</compress_threshold>  <!-- Strings below this size will not be compressed -->
            <compression_lib>gzip</compression_lib> <!-- Supports gzip, lzf, lz4 (as l4z), snappy and zstd -->
            <use_lua>0</use_lua> <!-- Set to 1 if Lua scripts should be used for some operations (recommended) -->
            <gc_scan_count>500</gc_scan_count> <!-- Number of tag members to scan per iteration during garbage collection (default: 500) -->
            <gc_exists_cache_size>300000</gc_exists_cache_size> <!-- Max size of local cache to reduce redundant EXISTS checks during GC (default: 300000) -->
            <gc_remove_chunk_size>100</gc_remove_chunk_size> <!-- Number of expired IDs to remove in a batch during garbage collection (default: 100) -->
            <load_from_slave>tcp://redis-slave:6379</load_from_slave> <!-- Perform reads from a different server --> 
          </backend_options>
        </cache>

        <!-- This is a child node of config/global for Magento Enterprise FPC -->
        <full_page_cache>
          <backend>Cm_Cache_Backend_Redis</backend>
          <backend_options>
            <server>127.0.0.1</server> <!-- or absolute path to unix socket -->
            <port>6379</port>
            <persistent></persistent> <!-- Specify unique string to enable persistent connections. E.g.: sess-db0; bugs with phpredis and php-fpm are known: https://github.com/nicolasff/phpredis/issues/70 -->
            <database>1</database> <!-- Redis database number; protection against accidental data loss is improved by not sharing databases -->
            <password></password> <!-- Specify if your Redis server requires authentication -->
            <force_standalone>0</force_standalone>  <!-- 0 for phpredis, 1 for standalone PHP -->
            <connect_retries>1</connect_retries>    <!-- Reduces errors due to random connection failures -->
            <lifetimelimit>57600</lifetimelimit>    <!-- 16 hours of lifetime for cache record -->
            <compress_data>0</compress_data>        <!-- DISABLE compression for EE FPC since it already uses compression -->
            <auto_expire_lifetime></auto_expire_lifetime> <!-- Force an expiry (Enterprise_PageCache will not set one) -->
            <auto_expire_refresh_on_load></auto_expire_refresh_on_load> <!-- Refresh keys when loaded (Keeps cache primed frequently requested resources) -->
          </backend_options>
        </full_page_cache>

## High Availability and Load Balancing Support

### Redis Sentinel

You may achieve high availability and load balancing using [Redis Sentinel](http://redis.io/topics/sentinel). To enable use of Redis Sentinel the `server`
specified should be a comma-separated list of Sentinel servers and the `sentinel_master` option should be specified
to indicate the name of the sentinel master set (e.g. 'mymaster'). If using `sentinel_master` you may also specify
`load_from_slaves` in which case a random slave will be chosen for performing reads in order to load balance across multiple Redis instances.
Using the value '1' indicates to only load from slaves and '2' to include the master in the random read slave selection.

Example configuration:

        <!-- This is a child node of config/global -->
        <cache>
          <backend>Cm_Cache_Backend_Redis</backend>
          <backend_options>
            <server>tcp://10.0.0.1:26379,tcp://10.0.0.2:26379,tcp://10.0.0.3:26379</server>
            <timeout>0.5</timeout>
            <sentinel_master>mymaster</sentinel_master>
            <sentinel_master_verify>1</sentinel_master_verify>
            <load_from_slaves>1</load_from_slaves>
          </backend_options>
        </cache>

#### Diagnosing READONLY errors

When a cache write returns `READONLY You can't write against a read only replica`, check which
Redis endpoint handled the write. Run `ROLE` on the Redis data endpoint using the application's
connection settings. For a managed service, also verify the endpoint type in the service console.

- For direct connections, `server` must direct writes to the primary. Use `load_from_slave` for
  optional replica reads.
- With Sentinel, `server` lists Sentinel endpoints. Ask Sentinel which Redis endpoint is primary
  for the configured `sentinel_master`, then run `ROLE` against that Redis endpoint. Repeat the
  check after a failover if errors persist. Use `load_from_slaves` for optional replica reads.

When reporting a persistent cache error, include the backend, Credis, PHP and Redis versions, a
stack trace, redacted cache backend options, and the Redis roles at the time of the error. Magento
session storage has its own Redis configuration. A trace through `Cm\RedisSession\Handler`
should be investigated using those session settings. [Redis ROLE reference](https://redis.io/docs/latest/commands/role/)

### Load Balancer or Service Discovery

It is also possible to achieve high availability by using other methods where you can specify separate connection addresses for the
master and slave(s). The `load_from_slave` option has been added for this purpose and this option does *not*
connect to a Sentinel server as the example above, although you probably would benefit from still having a Sentinel setup purely for
the easier replication and failover.

Examples would be to use a TCP load balancer (e.g. HAProxy) with separate ports for master and slaves, or a DNS-based system that
uses service discovery health checks to expose master and slaves via different DNS names. 

Example configuration:

        <!-- This is a child node of config/global -->
        <cache>
          <backend>Cm_Cache_Backend_Redis</backend>
          <backend_options>
            <server>tcp://redis-master:6379</server>
            <load_from_slave>tcp://redis-slaves:6379</load_from_slave>
            <master_write_only>0</master_write_only>  <!-- Use 1 to prevent reads from master -->
            <timeout>0.5</timeout>
          </backend_options>
        </cache>

### Static Configuration

You may also statically specify the master and slave servers by passing either an array to `load_from_slave` or a string
with multiple addresses separated by a comma.

        <!-- This is a child node of config/global -->
        <cache>
          <backend>Cm_Cache_Backend_Redis</backend>
          <backend_options>
            <server>tcp://redis-master:6379</server>
            <load_from_slave>tcp://redis-slave1:6379,tcp://redis-slave2:6379</load_from_slave>
            <master_write_only>0</master_write_only>  <!-- Use 1 to prevent reads from master -->
            <timeout>0.5</timeout>
          </backend_options>
        </cache>

### Redis Cluster

This backend requires a single writable primary for cache records and tag indexes. Use standalone
Redis, Redis Sentinel with an unsharded primary, or ElastiCache with cluster mode disabled.

Redis Cluster distributes keys across hash slots and sends `MOVED` or `ASK` replies when a client
contacts the wrong node. This backend cannot follow those redirects, and its multi-key cache and
tag operations require keys to share a hash slot in Cluster mode. Choosing database 0 or using a single node
address within a sharded cluster does not enable Redis Cluster support. See the
[Redis Cluster specification](https://redis.io/docs/latest/operate/oss_and_stack/reference/cluster-spec/).

### ElastiCache

The following example configuration lets you use ElastiCache Redis (cluster mode disabled) where the writes are sent to
the Primary node and reads are sent to the replicas. This lets you distribute the read traffic between the different nodes.  

The instructions to find the primary and read replica endpoints are [here](http://docs.aws.amazon.com/AmazonElastiCache/latest/UserGuide/Endpoints.html#Endpoints.Find.Redis).

        <!-- This is a child node of config/global/cache -->
        <backend_options>
          <server>primary-endpoint.0001.euw1.cache.amazonaws.com</server>
          <port>6379</port>
          <database>0</database>                    <!-- Make sure database is 0 -->
          <master_write_only>1</master_write_only>
          <load_from_slave>
            <node-001>
              <server>replica-endpoint-1.jwbaun.0001.euw1.cache.amazonaws.com</server>
              <port>6379</port>
            </node-001>
            <node-002>
              <server>replica-endpoint-2.jwbaun.0001.euw1.cache.amazonaws.com</server>
              <port>6379</port>
            </node-002>
          </load_from_slave>
        </backend_options>

#### DEPRECATION NOTICE

Previously the ElastiCache config instructions suggested setting up a `<cluster>` node but this functionality was flawed
and is no longer supported. The config is still parsed and loaded for backwards-compatibility but chooses a random slave
to read from rather than using md5 hash of the keys.

### Dragonfly

[Dragonfly](https://www.dragonflydb.io/) is a modern Redis-compatible in-memory data store. This backend includes support
for Dragonfly with the following considerations:

**Lua Scripts Compatibility**

Dragonfly requires explicit declaration of keys used in Lua scripts. This backend includes the necessary
`--!df flags=allow-undeclared-keys` annotations in all Lua scripts to enable compatibility.

**Performance Optimization**

For improved performance, you can run Dragonfly with disabled atomicity for Lua scripts:

```shell
dragonfly --default_lua_flags="disable-atomicity"
```

> **Warning:** When using `disable-atomicity`, Lua scripts will not execute atomically. Since the Lua scripts in this
> backend use global keys, there is a possibility of race conditions during concurrent operations. However, the final
> state should remain consistent. Additional testing in your specific environment is recommended before using this
> option in production.

# TUNING

 - The recommended "maxmemory-policy" is "volatile-lru". All tag metadata is non-volatile, so it is
   recommended to use key expirations unless non-volatile keys are absolutely necessary so that tag
   data cannot get evicted. So, be sure that the "maxmemory" is high enough to accommodate all
   the tag data and non-volatile data with enough room left for the volatile key data as well.
 - Automatic cleaning is optional and not recommended since it is slow and uses lots of memory.
 - Occasional (e.g. once a day) garbage collection is recommended if the entire cache is infrequently cleared and
   automatic cleaning is not enabled. The best solution is to run a cron job which does the garbage collection.
   (See "Example Garbage Collection Script" below.)
 - Garbage collection uses an iterative SSCAN-based approach in both Lua and non-Lua modes to avoid blocking Redis
   for extended periods. You can tune the performance in either mode with:
   - `gc_scan_count` (default: 500) - Number of tag members to scan per iteration. Higher values are faster but block longer.
   - `gc_exists_cache_size` (default: 300000) - Size of local cache to reduce redundant EXISTS checks across tags.
   - `gc_remove_chunk_size` (default: 100) - Number of expired IDs to remove in a batch. Smaller values yield control more frequently.
 - Non-Lua garbage collection removal is not atomic: a concurrent save between EXISTS and SREM can lose memberships; Lua mode re-checks EXISTS in its removal script.
 - Compression will have additional CPU overhead but may be worth it for memory savings and reduced traffic.
   For high-latency networks it may even improve performance. Use the
   [Magento Cache Benchmark](https://github.com/colinmollenhour/magento-cache-benchmark) to analyze your real-world
   compression performance and test your system's performance with different compression libraries.
   - gzip — Slowest but highest compression. Most likely you will not want to use above level 1 compression.
   - lzf — Fastest compress, fast decompress. Install: `sudo pecl install lzf`
   - snappy — Fastest decompress, fast compress. Download and install: [snappy](http://code.google.com/p/snappy/) and [php-snappy](http://code.google.com/p/php-snappy/)
 - Monitor your redis cache statistics with my modified [munin plugin](https://gist.github.com/1177716).
 - Enable persistent connections. Make sure that if you have multiple configurations connecting the persistent
   string is unique for each configuration so that "select" commands don't cause conflicts.
 - Use the `stats.php` script to inspect your cache to find over-sized or wasteful cache tags.

### Diagnosing BUSY errors

Redis can return `BUSY` to a client while a Lua script exceeds the server's busy-reply threshold.
The command in the error can be separate from the operation running the script. Check the Redis
slow log with `SLOWLOG GET` after the script finishes, and correlate it with the application logs
to identify the cache operation. If the error occurs during a broad tag clean, measure the size
of the affected tag sets and check the behavior on the current backend release.

On a test Redis instance, compare the operation with `use_lua` disabled and measure both request
latency and Redis load. Lua-disabled mode changes how tag operations are performed.
Changing Redis's busy-reply threshold changes when other clients start seeing the error.
It does not shorten script execution. See the
[Redis script execution limits](https://redis.io/docs/latest/develop/programmability/#maximum-execution-time).

If the error persists, report the backend, Credis, PHP and Redis versions, `use_lua` setting,
operation, tag cardinalities, and relevant logs with secrets and cached data removed.

### Example Garbage Collection Script (Magento)

    <?php PHP_SAPI == 'cli' or die('<h1>:P</h1>');
    ini_set('memory_limit','1024M');
    set_time_limit(0);
    error_reporting(E_ALL | E_STRICT);
    require_once 'app/Mage.php';
    Mage::app()->getCache()->getBackend()->clean('old');
    // uncomment this for Magento Enterprise Edition
    // Enterprise_PageCache_Model_Cache::getCacheInstance()->getFrontend()->getBackend()->clean('old');


# DEVELOPMENT

Please feel free to send Pull Requests to give back your improvements to the community!

You can run the unit tests locally with just Docker installed using a simple alias:

```shell
alias cm-cache-backend-redis='docker run --rm -it -e REDIS_SERVER=host.docker.internal -u $(id -u):$(id -g) -v ${COMPOSER_HOME:-$HOME/.composer}:/tmp -v $(pwd):/app --workdir /app cm-cache-backend-redis'
docker build . -t cm-cache-backend-redis
```

Then start a Redis server, install Composer dependencies and run tests like so: 
```shell
  docker run --rm -d -p 6379 --name cm-cache-backend-redis redis --maxmemory 20m --maxmemory-policy noeviction
  cm-cache-backend-redis composer install
  cm-cache-backend-redis composer run-script test
  cm-cache-backend-redis composer run-script php-cs-fixer -- --dry-run
```

```
@copyright  Copyright (c) 2022 Colin Mollenhour
This project is licensed under the "New BSD" license (see source).
```
