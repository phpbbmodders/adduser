<?php
/**
 *
 * Add User extension for the phpBB Forum Software package
 *
 * @copyright (c) 2026, phpBB Modders, https://www.phpbbmodders.com/
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace phpbbmodders\adduser\tests;

use phpbbmodders\adduser\export_store;

/**
 * Tests \phpbbmodders\adduser\export_store
 */
class export_store_test extends \phpbb_test_case
{
	/** @var string Temporary board root, with a trailing slash */
	protected $root;

	/** @var export_store */
	protected $store;

	protected function setUp(): void
	{
		parent::setUp();

		$this->root = sys_get_temp_dir() . '/adduser_export_store_' . bin2hex(random_bytes(4)) . '/';
		mkdir($this->root . 'store', 0755, true);
		$this->store = new export_store($this->root);
	}

	protected function tearDown(): void
	{
		$this->store->remove_all();
		foreach (glob($this->root . 'store/phpbbmodders_adduser/{,.}*', GLOB_BRACE) ?: [] as $path)
		{
			if (is_file($path))
			{
				unlink($path);
			}
		}
		@rmdir($this->root . 'store/phpbbmodders_adduser');
		@rmdir($this->root . 'store');
		@rmdir($this->root);

		parent::tearDown();
	}

	/**
	 * @param int $users Data lines to write
	 * @param int $time  Unix time for the name
	 * @return array create() result
	 */
	protected function create_file($users, $time)
	{
		return $this->store->create(function ($handle) use ($users) {
			fwrite($handle, "username,email,lang\r\n");
			for ($i = 0; $i < $users; $i++)
			{
				fwrite($handle, "user$i,user$i@example.com,en\r\n");
			}
			return $users;
		}, $time);
	}

	public static function name_data()
	{
		return [
			'made by create'	=> ['users-20261221-143000-0123456789abcdef.csv', true],
			'path traversal'	=> ['../config.php', false],
			'subfolder'			=> ['x/users-20261221-143000-0123456789abcdef.csv', false],
			'short random part'	=> ['users-20261221-143000-0123.csv', false],
			'upper case hex'	=> ['users-20261221-143000-0123456789ABCDEF.csv', false],
			'other extension'	=> ['users-20261221-143000-0123456789abcdef.php', false],
			'index'				=> ['index.htm', false],
			'not a string'		=> [['users-20261221-143000-0123456789abcdef.csv'], false],
		];
	}

	/**
	 * @dataProvider name_data
	 */
	public function test_is_valid_name($name, $expected)
	{
		$this->assertSame($expected, export_store::is_valid_name($name));
		$this->assertSame($expected ? $this->root . 'store/phpbbmodders_adduser/' . $name : null, $this->store->get_path($name));
	}

	public function test_create_lists_newest_first_with_user_counts()
	{
		$older = $this->create_file(3, gmmktime(10, 0, 0, 12, 20, 2026));
		$newer = $this->create_file(0, gmmktime(9, 30, 5, 12, 21, 2026));

		$this->assertSame(3, $older['users']);
		$this->assertSame(1, preg_match('/^users-20261220-100000-[0-9a-f]{16}\.csv$/', $older['name']));
		$this->assertFileExists($this->root . 'store/phpbbmodders_adduser/index.htm');

		$files = $this->store->list_files();

		$this->assertSame([$newer['name'], $older['name']], array_column($files, 'name'));
		$this->assertSame([0, 3], array_column($files, 'users'));
		$this->assertSame(gmmktime(9, 30, 5, 12, 21, 2026), $files[0]['time']);
		$this->assertSame(filesize($files[1]['path']), $files[1]['size']);
	}

	public function test_failed_writer_leaves_no_file()
	{
		try
		{
			$this->store->create(function ($handle) {
				fwrite($handle, 'partial');
				throw new \RuntimeException('write failed');
			});
			$this->fail('The exception was not passed on');
		}
		catch (\RuntimeException $e)
		{
			$this->assertSame('write failed', $e->getMessage());
		}

		$this->assertSame([], $this->store->list_files());
		$this->assertSame(['index.htm'], array_values(array_diff(scandir($this->root . 'store/phpbbmodders_adduser'), ['.', '..'])));
	}

	public function test_list_ignores_other_files()
	{
		$file = $this->create_file(1, null);
		file_put_contents($this->root . 'store/phpbbmodders_adduser/notes.csv', "x\n");

		$this->assertSame([$file['name']], array_column($this->store->list_files(), 'name'));

		unlink($this->root . 'store/phpbbmodders_adduser/notes.csv');
	}

	public function test_delete_only_takes_valid_names()
	{
		$file = $this->create_file(1, null);

		$this->assertFalse($this->store->delete('../store/phpbbmodders_adduser/' . $file['name']));
		$this->assertFalse($this->store->delete('users-20261221-143000-0123456789abcdef.csv'));
		$this->assertTrue($this->store->delete($file['name']));
		$this->assertSame([], $this->store->list_files());
	}

	public function test_remove_all_deletes_the_folder()
	{
		$this->create_file(2, null);
		touch($this->root . 'store/phpbbmodders_adduser/.users-20261221-143000-0123456789abcdef.csv.part');

		$this->store->remove_all();

		$this->assertFalse(is_dir($this->root . 'store/phpbbmodders_adduser'));
		$this->assertDirectoryExists($this->root . 'store');
	}

	public function test_remove_all_keeps_a_folder_with_other_files()
	{
		$this->create_file(1, null);
		file_put_contents($this->root . 'store/phpbbmodders_adduser/keep.txt', 'x');

		$this->store->remove_all();

		$this->assertSame(['keep.txt'], array_values(array_diff(scandir($this->root . 'store/phpbbmodders_adduser'), ['.', '..'])));
	}
}
