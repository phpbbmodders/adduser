<?php
/**
 *
 * Add User extension for the phpBB Forum Software package
 *
 * @copyright (c) 2026, phpBB Modders, https://www.phpbbmodders.com/
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace phpbbmodders\adduser;

/**
 * Keeps user export files in store/phpbbmodders_adduser/. phpBB's own
 * store/.htaccess denies web access to that folder, and each file name ends
 * in a random part, so files are only reachable through the ACP.
 *
 * Only names this class makes are ever read or deleted: anything else in the
 * folder is ignored, and a name from a request is checked against the same
 * pattern before it becomes a path.
 */
class export_store
{
	/** @var string Folder under the board root */
	const DIRECTORY = 'store/phpbbmodders_adduser';

	/** @var string Pattern of an export file name */
	const NAME_PATTERN = '/^users-(\d{4})(\d{2})(\d{2})-(\d{2})(\d{2})(\d{2})-[0-9a-f]{16}\.csv$/';

	/** @var string Absolute or board-relative path of the folder, with a trailing slash */
	protected $directory;

	/**
	 * @param string $phpbb_root_path Board root path, with a trailing slash
	 */
	public function __construct($phpbb_root_path)
	{
		$this->directory = $phpbb_root_path . self::DIRECTORY . '/';
	}

	/**
	 * Path of the export folder, with a trailing slash.
	 *
	 * @return string
	 */
	public function get_directory()
	{
		return $this->directory;
	}

	/**
	 * Whether a name is one this class makes.
	 *
	 * @param string $name File name
	 * @return bool
	 */
	public static function is_valid_name($name)
	{
		return is_string($name) && preg_match(self::NAME_PATTERN, $name) === 1;
	}

	/**
	 * Write a new export file atomically: the writer gets a temporary file,
	 * which is renamed into place only when it returns.
	 *
	 * @param callable $writer Receives an open stream and returns the number of users written
	 * @param int|null $time   Unix time for the name, null for now
	 * @return array ['name' => string, 'users' => int]
	 * @throws \RuntimeException When the folder or file cannot be written
	 */
	public function create(callable $writer, $time = null)
	{
		$this->ensure_directory();

		$name = 'users-' . gmdate('Ymd-His', $time ?? time()) . '-' . bin2hex(random_bytes(8)) . '.csv';
		$temp_path = $this->directory . '.' . $name . '.part';

		$handle = @fopen($temp_path, 'xb');

		if ($handle === false)
		{
			throw new \RuntimeException('The export file could not be created in ' . self::DIRECTORY . '.');
		}

		try
		{
			$users = $writer($handle);
		}
		catch (\Throwable $e)
		{
			fclose($handle);
			@unlink($temp_path);
			throw $e;
		}

		if (!fclose($handle) || !@rename($temp_path, $this->directory . $name))
		{
			@unlink($temp_path);
			throw new \RuntimeException('The export file could not be saved in ' . self::DIRECTORY . '.');
		}

		return ['name' => $name, 'users' => (int) $users];
	}

	/**
	 * List the export files, newest first.
	 *
	 * @return array[] Each with name, path, time (Unix time from the name), size (bytes) and users
	 */
	public function list_files()
	{
		if (!is_dir($this->directory))
		{
			return [];
		}

		$files = [];

		foreach (scandir($this->directory) ?: [] as $name)
		{
			$path = $this->get_path($name);

			if ($path === null || !is_file($path))
			{
				continue;
			}

			preg_match(self::NAME_PATTERN, $name, $match);

			$files[] = [
				'name'	=> $name,
				'path'	=> $path,
				'time'	=> gmmktime((int) $match[4], (int) $match[5], (int) $match[6], (int) $match[2], (int) $match[3], (int) $match[1]),
				'size'	=> (int) filesize($path),
				'users'	=> $this->count_users($path),
			];
		}

		usort($files, function ($a, $b) {
			return [$b['time'], $b['name']] <=> [$a['time'], $a['name']];
		});

		return $files;
	}

	/**
	 * Path of an export file from its name.
	 *
	 * @param string $name File name, e.g. from a request
	 * @return string|null Path, or null when the name is not one this class makes
	 */
	public function get_path($name)
	{
		return self::is_valid_name($name) ? $this->directory . $name : null;
	}

	/**
	 * Delete one export file.
	 *
	 * @param string $name File name
	 * @return bool Whether a file was deleted
	 */
	public function delete($name)
	{
		$path = $this->get_path($name);

		return $path !== null && is_file($path) && @unlink($path);
	}

	/**
	 * Delete every export file, leftover temporary files and the folder
	 * itself. Used when the extension's data is deleted.
	 *
	 * @return void
	 */
	public function remove_all()
	{
		if (!is_dir($this->directory) || is_link(rtrim($this->directory, '/')))
		{
			return;
		}

		foreach (scandir($this->directory) ?: [] as $name)
		{
			$temp_name = (strpos($name, '.') === 0 && substr($name, -5) === '.part') ? substr($name, 1, -5) : '';

			if (self::is_valid_name($name) || self::is_valid_name($temp_name) || $name === 'index.htm')
			{
				@unlink($this->directory . $name);
			}
		}

		// Left in place if anything else was put there
		@rmdir($this->directory);
	}

	/**
	 * Create the folder, with an empty index.htm like phpBB's own folders.
	 *
	 * @return void
	 * @throws \RuntimeException
	 */
	protected function ensure_directory()
	{
		if (!is_dir($this->directory) && !@mkdir($this->directory, 0755) && !is_dir($this->directory))
		{
			throw new \RuntimeException('The folder ' . self::DIRECTORY . ' could not be created. Check that store/ is writable.');
		}

		if (!file_exists($this->directory . 'index.htm'))
		{
			@file_put_contents($this->directory . 'index.htm', '');
		}
	}

	/**
	 * Number of users in an export file: its lines, less the header row.
	 * Usernames, email addresses and the other columns cannot hold a line
	 * break, so every record is one line.
	 *
	 * @param string $path
	 * @return int
	 */
	protected function count_users($path)
	{
		$handle = @fopen($path, 'rb');

		if ($handle === false)
		{
			return 0;
		}

		$lines = 0;

		while (!feof($handle))
		{
			$lines += substr_count((string) fread($handle, 65536), "\n");
		}
		fclose($handle);

		return max(0, $lines - 1);
	}
}
