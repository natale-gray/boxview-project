<?php

function app_data_path(): string
{
    $configured = getenv('BOXVIEW_DATA_FILE');
    return $configured !== false && $configured !== ''
        ? $configured
        : dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'app-data.json';
}

function with_app_store(callable $callback, bool $write = false)
{
    $path = app_data_path();
    $directory = dirname($path);
    if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
        throw new RuntimeException('Could not create the app data directory.');
    }

    $readOnly = !$write && is_file($path) && filesize($path) > 0;
    $file = fopen($path, $readOnly ? 'r' : 'c+');
    if ($file === false) {
        throw new RuntimeException('Could not open the app data file.');
    }
    if (!flock($file, $readOnly ? LOCK_SH : LOCK_EX)) {
        fclose($file);
        throw new RuntimeException('Could not lock the app data file.');
    }

    try {
        rewind($file);
        $contents = stream_get_contents($file);
        if ($contents === false) {
            throw new RuntimeException('Could not read the app data file.');
        }

        $initialized = trim($contents) === '';
        if ($initialized) {
            $store = require __DIR__ . '/seed.php';
        } else {
            $store = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($store) || !isset($store['movies'], $store['users'], $store['reviews'])) {
                throw new RuntimeException('The app data file has an invalid structure.');
            }
        }

        $result = $callback($store);
        if ($initialized && $readOnly) {
            throw new RuntimeException('The app data file is empty and must be writable to initialize.');
        }
        if ($write || $initialized) {
            $json = json_encode($store, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            rewind($file);
            if (!ftruncate($file, 0)) {
                throw new RuntimeException('Could not update the app data file.');
            }
            $length = strlen($json);
            $offset = 0;
            while ($offset < $length) {
                $written = fwrite($file, substr($json, $offset));
                if ($written === false || $written === 0) {
                    throw new RuntimeException('Could not write the app data file.');
                }
                $offset += $written;
            }
            if (!fflush($file)) {
                throw new RuntimeException('Could not flush the app data file.');
            }
        }

        return $result;
    } finally {
        flock($file, LOCK_UN);
        fclose($file);
    }
}

function app_store_read(callable $callback)
{
    if (app_storage_driver() === 'mysql') {
        return app_mysql_store_read($callback);
    }
    return with_app_store($callback, false);
}

function app_store_write(callable $callback)
{
    if (app_storage_driver() === 'mysql') {
        return app_mysql_store_write($callback);
    }
    return with_app_store($callback, true);
}

require_once __DIR__ . '/mysql-store.php';
