<?php

class Test_S3_Uploads_Stream_Wrapper extends WP_UnitTestCase {

	protected $s3 = null;

	public function setUp(): void {
		parent::setUp();
	}

	public function tearDown(): void {
		stream_wrapper_unregister( 's3' );
		S3_Uploads\Plugin::get_instance()->register_stream_wrapper();
		parent::tearDown();
	}

	public function test_stream_wrapper_is_registered() {
		$this->assertTrue( in_array( 's3', stream_get_wrappers() ) );
	}

	public function test_copy_via_stream_wrapper() {

		$local_path = dirname( __FILE__ ) . '/data/sunflower.jpg';
		$remote_path = 's3://' . S3_UPLOADS_BUCKET . '/sunflower.jpg';
		$result = copy( $local_path, $remote_path );
		$this->assertTrue( $result );
		$this->assertEquals( file_get_contents( $local_path ), file_get_contents( $remote_path ) );
	}

	public function test_rename_via_stream_wrapper() {

		copy( dirname( __FILE__ ) . '/data/sunflower.jpg', 's3://' . S3_UPLOADS_BUCKET . '/sunflower.jpg' );
		$result = rename( 's3://' . S3_UPLOADS_BUCKET . '/sunflower.jpg', 's3://' . S3_UPLOADS_BUCKET . '/sunflower-test.jpg' );
		$this->assertTrue( $result );
		$this->assertTrue( file_exists( 's3://' . S3_UPLOADS_BUCKET . '/sunflower-test.jpg' ) );
	}

	public function test_unlink_via_stream_wrapper() {

		copy( dirname( __FILE__ ) . '/data/sunflower.jpg', 's3://' . S3_UPLOADS_BUCKET . '/sunflower.jpg' );
		$result = unlink( 's3://' . S3_UPLOADS_BUCKET . '/sunflower.jpg' );
		$this->assertTrue( $result );
		$this->assertFalse( file_exists( 's3://' . S3_UPLOADS_BUCKET . '/sunflower.jpg' ) );
	}

	public function test_copy_via_stream_wrapper_fails_on_invalid_permission() {

		stream_wrapper_unregister( 's3' );

		$uploads = new S3_Uploads\Plugin( S3_UPLOADS_BUCKET, S3_UPLOADS_KEY, '123', null, S3_UPLOADS_REGION );
		$uploads->register_stream_wrapper();

		$bucket_root = strtok( S3_UPLOADS_BUCKET, '/' );
		$result = @copy( dirname( __FILE__ ) . '/data/sunflower.jpg', 's3://' . $bucket_root . '/sunflower.jpg' );

		$this->assertFalse( $result );
	}

	public function test_rename_via_stream_wrapper_fails_on_invalid_permission() {

		copy( dirname( __FILE__ ) . '/data/sunflower.jpg', 's3://' . S3_UPLOADS_BUCKET . '/sunflower.jpg' );

		stream_wrapper_unregister( 's3' );

		$uploads = new S3_Uploads\Plugin( S3_UPLOADS_BUCKET, S3_UPLOADS_KEY, '123', null, S3_UPLOADS_REGION );
		$uploads->register_stream_wrapper();

		$bucket_root = strtok( S3_UPLOADS_BUCKET, '/' );
		$result = @rename( 's3://' . S3_UPLOADS_BUCKET . '/sunflower.jpg', 's3://' . $bucket_root . '/sunflower.jpg' );

		$this->assertFalse( $result );
	}

	/**
	 * As s3 doesn't have directories, we expect that mkdir does not cause any s3
	 * connectivity.
	 */
	public function test_file_exists_on_dir_does_not_cause_network_activity() {

		$bucket_root = strtok( S3_UPLOADS_BUCKET, '/' );

		// result would fail as we don't have permission to write here.
		$result = file_exists( 's3://' . $bucket_root . '/some_dir' );
		$this->assertTrue( $result );

		$result = is_dir( 's3://' . $bucket_root . '/some_dir' );
		$this->assertTrue( $result );
	}

	public function get_file_exists_via_stream_wrapper() {
		copy( dirname( __FILE__ ) . '/data/sunflower.jpg', 's3://' . S3_UPLOADS_BUCKET . '/sunflower.jpg' );
		$this->assertTrue( file_exists( 's3://' . S3_UPLOADS_BUCKET . '/sunflower.jpg' ) );
		$this->assertFalse( file_exists( 's3://' . S3_UPLOADS_BUCKET . '/sunflower-missing.jpg' ) );
	}

	public function test_getimagesize_via_stream_wrapper() {

		copy( dirname( __FILE__ ) . '/data/sunflower.jpg', 's3://' . S3_UPLOADS_BUCKET . '/sunflower.jpg' );
		$file = 's3://' . S3_UPLOADS_BUCKET . '/sunflower.jpg';

		$image = getimagesize( $file );

		$this->assertEquals( array(
			640,
			419,
			2,
			'width="640" height="419"',
			'bits' => 8,
			'channels' => 3,
			'mime' => 'image/jpeg',
		), $image );
	}

	public function test_stream_wrapper_supports_seeking() {

		$file = 's3://' . S3_UPLOADS_BUCKET . '/sunflower.jpg';
		copy( dirname( __FILE__ ) . '/data/sunflower.jpg', $file );

		$f = fopen( $file, 'r' );
		$result = fseek( $f, 0, SEEK_END );
		fclose( $f );

		$this->assertEquals( 0, $result );
	}

	public function test_wp_handle_upload() {

		$path = tempnam( sys_get_temp_dir(), 'sunflower' ) . '.jpg';
		copy( dirname( __FILE__ ) . '/data/sunflower.jpg', $path );
		$contents = file_get_contents( $path );
		$file = array(
			'error'    => null,
			'tmp_name' => $path,
			'name'     => 'can.jpg',
			'size'     => filesize( $path ),
 		);

		$result = wp_handle_upload( $file, array( 'test_form' => false, 'test_size' => false, 'action' => 'wp_handle_sideload' ) );

		$this->assertTrue( empty( $result['error'] ) );
		$this->assertTrue( file_exists( $result['file'] ) );
		$this->assertEquals( $contents, file_get_contents( $result['file'] ) );
	}

	public function test_list_directory_with_wildcard() {
		$upload_dir = wp_upload_dir();

		file_put_contents( $upload_dir['path'] . '/my-file-scaled.jpg', '' );
		file_put_contents( $upload_dir['path'] . '/some-file-scaled.jpg', '' );
		$files = scandir( $upload_dir['path'] . '/my-file*' );
		$this->assertEquals(
			[
				'my-file-scaled.jpg',
			],
			$files
		);
	}

	private function mock_listing( ...$responses ) {
		$handler = new Aws\MockHandler( $responses );
		$client = new Aws\S3\S3Client( [
			'region'      => 'us-east-1',
			'version'     => 'latest',
			'credentials' => false,
			'handler'     => $handler,
			'retries'     => 0,
		] );
		$plugin = $this->createMock( S3_Uploads\Plugin::class );
		$plugin->method( 's3' )->willReturn( $client );
		S3_Uploads\Stream_Wrapper::register( $plugin );
		return $handler;
	}

	public function test_failed_listing_cannot_open_directory() {
		$error = new Aws\S3\Exception\S3Exception( 'Cannot list bucket', new Aws\Command( 'ListObjectsV2' ) );
		$this->mock_listing( $error, $error );

		$this->assertFalse( @opendir( 's3://tests/uploads' ) );
		$this->assertFalse( @scandir( 's3://tests/uploads' ) );
	}

	private function first_listing_page() {
		return new Aws\Result( [
			'Contents'              => [ [ 'Key' => 'uploads/first.txt' ] ],
			'IsTruncated'           => true,
			'NextContinuationToken' => 'next',
		] );
	}

	public function test_scandir_does_not_return_a_partial_listing() {
		$this->mock_listing(
			$this->first_listing_page(),
			new Aws\S3\Exception\S3Exception( 'Second page failed', new Aws\Command( 'ListObjectsV2' ) )
		);

		$this->assertFalse( @scandir( 's3://tests/uploads' ) );
	}

	public function test_readdir_stops_at_a_failed_page() {
		$this->mock_listing(
			$this->first_listing_page(),
			new Aws\S3\Exception\S3Exception( 'Second page failed', new Aws\Command( 'ListObjectsV2' ) )
		);

		$dir = opendir( 's3://tests/uploads' );
		$this->assertSame( 'first.txt', @readdir( $dir ) );
		$this->assertFalse( readdir( $dir ) );
		closedir( $dir );
	}

	public function test_opendir_still_streams_pages() {
		$handler = $this->mock_listing(
			$this->first_listing_page(),
			new Aws\Result( [ 'CommonPrefixes' => [ [ 'Prefix' => 'uploads/subdir/' ] ] ] )
		);

		$dir = opendir( 's3://tests/uploads' );
		$this->assertCount( 1, $handler );
		$this->assertSame( 'first.txt', readdir( $dir ) );
		$this->assertSame( 'subdir', readdir( $dir ) );
		$this->assertFalse( readdir( $dir ) );
		closedir( $dir );
	}
}
