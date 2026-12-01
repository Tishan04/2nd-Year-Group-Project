<?php

function applicationDirectory(): string
{
    $directory = getenv("RESQ_APPLICATION_STORAGE");
    if (!$directory) {
        $directory = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . "resq_private_applications";
    }

    if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException("Application storage is unavailable.");
    }

    $path = realpath($directory);
    $root = realpath($_SERVER["DOCUMENT_ROOT"] ?? "");
    if (!$path || !$root) {
        throw new RuntimeException("Application storage is unavailable.");
    }

    $pathCheck = strtolower(str_replace("\\", "/", $path));
    $rootCheck = rtrim(strtolower(str_replace("\\", "/", $root)), "/");
    if ($pathCheck === $rootCheck || strpos($pathCheck, $rootCheck . "/") === 0) {
        throw new RuntimeException("Set RESQ_APPLICATION_STORAGE to a folder outside the web root.");
    }

    return $path;
}
