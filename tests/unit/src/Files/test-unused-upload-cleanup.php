<?php
/**
 * Execution of the abandoned-upload cleanup sweep.
 *
 * @package PPOM
 */

require_once dirname( __DIR__, 2 ) . '/class-ppom-test-case.php';

use PPOM\Files\Handler;

/**
 * @covers \PPOM\Files\Handler::files_removed_unused_images
 */
class Test_Unused_Upload_Cleanup extends PPOM_Test_Case {

	private $directory;

	public function setUp(): void {
		parent::setUp();

		$this->directory = get_temp_dir() . 'ppom-cleanup-' . wp_generate_password( 12, false ) . '/';
		wp_mkdir_p( $this->directory );
		add_filter( 'ppom_dir_path', array( $this, 'cleanup_directory' ) );
	}

	public function tearDown(): void {
		remove_filter( 'ppom_dir_path', array( $this, 'cleanup_directory' ) );
		parent::tearDown();

		if ( is_dir( $this->directory . 'confirmed' ) ) {
			rmdir( $this->directory . 'confirmed' );
		}
		if ( is_dir( $this->directory ) ) {
			rmdir( $this->directory );
		}
	}

	public function cleanup_directory(): string {
		return $this->directory;
	}

	private function upload( string $name, int $days_old ): string {
		$path              = $this->directory . $name;
		$this->artifacts[] = $path;
		file_put_contents( $path, 'upload' );
		touch( $path, time() - $days_old * DAY_IN_SECONDS );

		return $path;
	}

	public function test_disabled_cleanup_keeps_old_uploads(): void {
		$path = $this->upload( 'old.txt', 8 );
		add_filter( 'ppom_remove_unused_images', '__return_false' );

		try {
			do_action( 'do_action_remove_images' );
			$this->assertFileExists( $path );
		} finally {
			remove_filter( 'ppom_remove_unused_images', '__return_false' );
		}
	}

	public function test_cleanup_skips_a_missing_directory(): void {
		rmdir( $this->directory );

		do_action( 'do_action_remove_images' );

		$this->assertDirectoryDoesNotExist( $this->directory );
	}

	public function test_cleanup_skips_failed_directory_setup(): void {
		$blocker = $this->upload( 'blocker', 0 );
		$filter  = static function ( $uploads ) use ( $blocker ) {
			$uploads['basedir'] = $blocker;
			return $uploads;
		};
		remove_filter( 'ppom_dir_path', array( $this, 'cleanup_directory' ) );
		add_filter( 'upload_dir', $filter );

		try {
			$this->assertNull( Handler::get_dir_path() );
			do_action( 'do_action_remove_images' );
			$this->assertFileExists( $blocker );
		} finally {
			remove_filter( 'upload_dir', $filter );
		}
	}

	public function test_cleanup_skips_a_directory_that_disappears_before_opening(): void {
		$remove_directory = function () {
			rmdir( $this->directory );
			return true;
		};
		$warnings = array();
		add_filter( 'ppom_remove_unused_images', $remove_directory );
		set_error_handler(
			static function ( $severity, $message ) use ( &$warnings ) {
				if ( E_WARNING === $severity && 0 === strpos( $message, 'opendir(' ) ) {
					$warnings[] = $message;
					return true;
				}
				return false;
			}
		);

		try {
			do_action( 'do_action_remove_images' );
			$this->assertCount( 1, $warnings );
			$this->assertDirectoryDoesNotExist( $this->directory );
		} finally {
			restore_error_handler();
			remove_filter( 'ppom_remove_unused_images', $remove_directory );
		}
	}

	public function test_enabled_cleanup_preserves_the_age_threshold_and_subdirectories(): void {
		$old      = $this->upload( 'old.txt', 8 );
		$recent   = $this->upload( 'recent.txt', 1 );
		$boundary = $this->upload( 'boundary.txt', 7 );
		wp_mkdir_p( $this->directory . 'confirmed' );
		$nested = $this->upload( 'confirmed/old.txt', 8 );

		do_action( 'do_action_remove_images' );

		$this->assertFileDoesNotExist( $old );
		$this->assertFileExists( $recent );
		$this->assertFileExists( $boundary );
		$this->assertFileExists( $nested );
	}
}
