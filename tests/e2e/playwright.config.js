/**
 * Settings for the browser tests. See tests/README.md.
 */

const { defineConfig, devices } = require( '@playwright/test' );
const { E2E_DIR, PORT, URL } = require( './lib/site.js' );

module.exports = defineConfig( {
	testDir: './specs',
	outputDir: './results',
	fullyParallel: true,
	workers: process.env.CI ? 3 : 4,
	forbidOnly: !! process.env.CI,
	// Once, so that a slow moment on a shared computer isn't reported as a
	// bug. One that passes the second time is still listed as flaky.
	retries: process.env.CI ? 1 : 0,
	// The editor takes its time, and more of it on GitHub's computers.
	timeout: process.env.CI ? 90_000 : 45_000,
	expect: { timeout: process.env.CI ? 20_000 : 10_000 },
	reporter: process.env.CI
		? [ [ 'list' ], [ 'github' ], [ 'html', { open: 'never' } ] ]
		: [ [ 'list' ] ],

	globalSetup: './lib/sign-in.js',
	globalTeardown: './lib/check-log.js',

	webServer: {
		command: './serve.sh',
		url: `${ URL }/wp-login.php`,
		env: { E2E_DIR, E2E_PORT: String( PORT ), E2E_URL: URL },
		timeout: 120_000,
		stderr: 'pipe',
		// Every run starts from a new site.
		reuseExistingServer: false,
	},

	use: {
		baseURL: URL,
		locale: 'en-US',
		timezoneId: 'America/New_York',
		viewport: { width: 1280, height: 900 },
		trace: 'retain-on-failure',
		screenshot: 'only-on-failure',
	},

	projects: [
		{
			name: 'chromium',
			use: { ...devices[ 'Desktop Chrome' ] },
		},
		{
			name: 'firefox',
			use: { ...devices[ 'Desktop Firefox' ] },
		},
		{
			name: 'webkit',
			use: { ...devices[ 'Desktop Safari' ] },
		},
	],
} );
