<?php
/**
 * Optional Redis cache for the heavier read queries.
 * Off unless MYCRM_REDIS_HOST is set in wp-config.php. If Redis is down, queries run as usual.
 *
 *   define('MYCRM_REDIS_HOST', '127.0.0.1');   // or a socket path such as '/home/u123/.redis/redis.sock'
 *   define('MYCRM_REDIS_PORT', 6379);          // optional
 *   define('MYCRM_REDIS_PASSWORD', 'secret');  // optional
 *
 * Any write to a CRM table, a user or a setting bumps a generation number, so old entries are never read again.
 * Talks to Redis over a plain socket: no PHP extension or other plugin needed.
 */
if (!defined('ABSPATH')) { exit; }

/** One Redis command. Returns null on any failure, and stops trying for the rest of the request. */
function mycrms_redis(string ...$args) {
    static $conn = null;
    if ($conn === false) { return null; }
    if ($conn === null) {
        $host = defined('MYCRM_REDIS_HOST') ? (string) MYCRM_REDIS_HOST : '';
        if ($host === '') { $conn = false; return null; }
        $address = $host[0] === '/' ? 'unix://' . $host : 'tcp://' . $host . ':' . (defined('MYCRM_REDIS_PORT') ? (int) MYCRM_REDIS_PORT : 6379);
        $conn = @stream_socket_client($address, $errno, $error, 0.2);
        if (!$conn) { $conn = false; return null; }
        stream_set_timeout($conn, 0, 300000);
        if (defined('MYCRM_REDIS_PASSWORD') && (string) MYCRM_REDIS_PASSWORD !== ''
            && mycrms_redis('AUTH', (string) MYCRM_REDIS_PASSWORD) !== 'OK') { $conn = false; return null; }
    }
    $out = '*' . count($args) . "\r\n";
    foreach ($args as $arg) { $out .= '$' . strlen($arg) . "\r\n" . $arg . "\r\n"; }
    if (@fwrite($conn, $out) !== strlen($out)) { $conn = false; return null; }
    $line = @fgets($conn);
    if ($line === false || $line === '') { $conn = false; return null; }
    $type = $line[0]; $body = rtrim(substr($line, 1), "\r\n");
    if ($type === '+') { return $body; }
    if ($type === ':') { return (int) $body; }
    if ($type === '$') {
        $length = (int) $body;
        if ($length < 0) { return null; } // no such key
        $data = '';
        while (strlen($data) < $length + 2) {
            $part = @fread($conn, $length + 2 - strlen($data));
            if ($part === false || $part === '') { $conn = false; return null; }
            $data .= $part;
        }
        return substr($data, 0, $length);
    }
    $conn = false; // error reply or something unexpected
    return null;
}

/** Keys are separate for every site sharing one Redis. */
function mycrms_cache_prefix(): string {
    global $wpdb;
    return 'mycrm:' . substr(md5((defined('DB_NAME') ? DB_NAME : '') . '|' . $wpdb->prefix . '|' . ABSPATH), 0, 12) . ':';
}

/**
 * Run a read query through the cache.
 * The key is the final SQL, which already holds the user's scope, so one user never gets another's rows.
 * Do not use it for SQL that contains the current time: it would never be read twice.
 * @param string $method get_var, get_results or get_col
 */
function mycrms_cached(string $method, string $sql, int $ttl = 60) {
    global $wpdb;
    $generation = defined('MYCRM_REDIS_HOST') ? mycrms_redis('GET', mycrms_cache_prefix() . 'gen') : null;
    if (!defined('MYCRM_REDIS_HOST')) { return $wpdb->$method($sql); }
    // prepare() marks "%" with a random per-request token; take it out so the key is stable.
    $key = mycrms_cache_prefix() . (int) $generation . ':' . md5($method . '|' . $wpdb->remove_placeholder_escape($sql));
    $hit = mycrms_redis('GET', $key);
    if (is_string($hit)) {
        $box = json_decode($hit); // JSON, not unserialize(): a shared Redis must not be able to create PHP objects
        if (is_object($box) && property_exists($box, 'v')) { return $box->v; }
    }
    $value = $wpdb->$method($sql);
    if ((string) $wpdb->last_error === '') {
        $json = wp_json_encode(['v' => $value]);
        if (is_string($json)) { mycrms_redis('SETEX', $key, (string) $ttl, $json); }
    }
    return $value;
}

function mycrms_cache_flush(): void {
    if (defined('MYCRM_REDIS_HOST')) { mycrms_redis('INCR', mycrms_cache_prefix() . 'gen'); }
}

if (defined('MYCRM_REDIS_HOST')) {
    // Every write goes through this filter, so no save handler has to remember to clear the cache.
    add_filter('query', function ($sql) {
        global $wpdb;
        static $hooked = false;
        if (preg_match('/^\s*(INSERT|UPDATE|DELETE|REPLACE|TRUNCATE|ALTER|DROP)\b/i', (string) $sql)
            && preg_match('/' . preg_quote($wpdb->prefix, '/') . '(crm_|users|usermeta)|mycrm/i', substr((string) $sql, 0, 400))
            && !preg_match('/crm_huddles|crm_dm\b|mycrm_huddle_seen/', substr((string) $sql, 0, 400))) { // huddle polling must not empty the cache
            mycrms_cache_flush();
            // And once more after the last write has really finished.
            if (!$hooked) { $hooked = true; add_action('shutdown', 'mycrms_cache_flush'); }
        }
        return $sql;
    });
}
