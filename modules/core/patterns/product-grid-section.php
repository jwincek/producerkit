<?php
/**
 * Content of the "Portfolio section" pattern. See ProductGrid\register_pattern().
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

echo \ProducerKit\Core\ProductGrid\section_markup( \ProducerKit\DefaultPages\published_url( 'catalog' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Block markup for the pattern registry, not a page. Its text and URL are escaped as it is built.
