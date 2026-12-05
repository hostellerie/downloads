<?php
// Load each translation without bootstrapping Geeklog Core.
error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});
foreach (glob(dirname(__DIR__) . '/language/*.php') as $file) {
    unset($LANG_DLM, $PLG_downloads_MESSAGE3002, $LANG24, $LANG32, $LANG_postmodes);
    require $file;
    foreach (array('toolbar','toolbar1','toolbar2','toolbar3','toolbar4','toolbar5') as $key) {
        if (!isset($LANG_DLM[$key]) || !is_string($LANG_DLM[$key]) || $LANG_DLM[$key] === '') {
            throw new RuntimeException(basename($file) . ': missing ' . $key);
        }
    }
    if (empty($PLG_downloads_MESSAGE3002)) {
        throw new RuntimeException(basename($file) . ': missing upgrade message');
    }
    echo basename($file) . ": OK\n";
}
restore_error_handler();
