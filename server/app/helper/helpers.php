<?php


/**
 * Split from a single 2000+ line file into app/helper/helpers/*.php by
 * responsibility. Every global function kept
 * its exact body, function_exists() guard, and doc comment — only the file
 * boundary moved, and each part declares the `use` imports it needs. This
 * file stays the one composer.json "files" autoload entry.
 */
require_once __DIR__ . '/helpers/text_and_numbers.php';
require_once __DIR__ . '/helpers/crypto_and_misc.php';
require_once __DIR__ . '/helpers/queue_dispatch.php';
require_once __DIR__ . '/helpers/media_and_uploads.php';
require_once __DIR__ . '/helpers/ui_presentation.php';
require_once __DIR__ . '/helpers/routing_and_urls.php';
require_once __DIR__ . '/helpers/settings_and_cache.php';
