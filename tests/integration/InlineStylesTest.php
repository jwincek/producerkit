<?php
/**
 * CSS printed from PHP is out of the linter's sight.
 *
 * `padding: 0.2rem: 0.5rem` sat in one of these for months. A browser drops
 * the whole declaration without a word, so the availability badge on every
 * product page simply had no padding.
 */

declare(strict_types=1);

final class InlineStylesTest extends WP_UnitTestCase {

	public function test_no_declaration_has_a_second_colon(): void {
		$root = dirname( __DIR__, 2 );
		$seen = 0;

		foreach ( [ 'includes', 'modules', 'blocks' ] as $dir ) {
			foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( "{$root}/{$dir}" ) ) as $file ) {
				if ( 'php' !== $file->getExtension() ) {
					continue;
				}

				$code = (string) file_get_contents( $file->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading a file of the plugin's own.
				preg_match_all( '#<style[^>]*>(.*?)</style>#s', $code, $sheets );

				foreach ( $sheets[1] as $sheet ) {
					++$seen;
					$this->assertDoesNotMatchRegularExpression(
						'/^\s*[a-z-]+:\s*[\w.%-]+:\s/m',
						$sheet,
						$file->getFilename() . ' has a declaration the browser will drop.'
					);
				}
			}
		}

		$this->assertGreaterThan( 0, $seen, 'No styles were found, so nothing was checked.' );
	}
}
