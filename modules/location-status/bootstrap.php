<?php
/**
 * Location Status module bootstrap.
 *
 * Real-time open/closed status for a stand, studio or shop.
 * Toggle from the field, display on the site.
 */

declare(strict_types=1);

namespace ProducerKit\LocationStatus;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/includes/meta-extensions.php';
require_once __DIR__ . '/includes/rest-extensions.php';
require_once __DIR__ . '/includes/admin-bar.php';
require_once __DIR__ . '/includes/abilities.php';
