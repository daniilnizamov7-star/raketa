<?php
// Atomic per-IP counters shared by the public handlers of this site.
function raketa_rate_allowed($bucket, $limit, $window, $increment = true) {
    $ip = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : 'unknown';
    $name = 'raketa-rate-' . hash('sha256', __DIR__ . '|' . $bucket . '|' . $ip);
    $path = rtrim(sys_get_temp_dir(), '/\\') . '/' . $name . '.json';
    $file = @fopen($path, 'c+');
    if ($file === false) throw new RuntimeException('Rate counter unavailable');
    if (!flock($file, LOCK_EX)) {
        fclose($file);
        throw new RuntimeException('Rate counter lock unavailable');
    }
    try {
        $now = time();
        $stored = stream_get_contents($file, 65536);
        $times = json_decode($stored, true);
        if (!is_array($times)) $times = array();
        $times = array_values(array_filter($times, function ($timestamp) use ($now, $window) {
            return is_int($timestamp) && $timestamp > $now - $window && $timestamp <= $now;
        }));
        $allowed = count($times) < $limit;
        if ($increment && $allowed) $times[] = $now;
        $encoded = json_encode($times);
        rewind($file);
        if (!ftruncate($file, 0) || fwrite($file, $encoded) !== strlen($encoded) || !fflush($file)) {
            throw new RuntimeException('Rate counter write unavailable');
        }
        return $allowed;
    } finally {
        flock($file, LOCK_UN);
        fclose($file);
    }
}
