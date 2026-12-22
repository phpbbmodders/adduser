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
 * Writes the board's users to a CSV file in the format the Add users from
 * CSV page reads: a header row, then username, email, lang and, when
 * birthdays are included, birthday (DD-MM-YYYY). Passwords are never written.
 *
 * Bots and the anonymous user are never exported. Active normal users and
 * founders always are; inactive users only when asked for.
 */
class user_export
{
	/** @var int Users read per query */
	const BATCH_SIZE = 500;

	/** @var \phpbb\db\driver\driver_interface */
	protected $db;

	/** @var string */
	protected $users_table;

	/** @var string */
	protected $user_group_table;

	/**
	 * @param \phpbb\db\driver\driver_interface $db
	 * @param string                            $users_table      USERS_TABLE
	 * @param string                            $user_group_table USER_GROUP_TABLE
	 */
	public function __construct(\phpbb\db\driver\driver_interface $db, $users_table, $user_group_table)
	{
		$this->db = $db;
		$this->users_table = $users_table;
		$this->user_group_table = $user_group_table;
	}

	/**
	 * Column names of the header row.
	 *
	 * @param bool $with_birthday Whether the birthday column is included
	 * @return string[]
	 */
	public static function columns($with_birthday)
	{
		return $with_birthday ? ['username', 'email', 'lang', 'birthday'] : ['username', 'email', 'lang'];
	}

	/**
	 * Turn a stored user_birthday (" d- m-yyyy", the year 0 when not given)
	 * into the DD-MM-YYYY form the CSV import reads.
	 *
	 * @param string $user_birthday Value of users.user_birthday
	 * @return string DD-MM-YYYY, or '' when no birthday is set
	 */
	public static function format_birthday($user_birthday)
	{
		if (!preg_match('/^\s*(\d{1,2})-\s*(\d{1,2})-\s*(\d{1,4})$/', (string) $user_birthday, $match))
		{
			return '';
		}

		$day = (int) $match[1];
		$month = (int) $match[2];

		if (!$day || !$month)
		{
			return '';
		}

		return sprintf('%02d-%02d-%04d', $day, $month, (int) $match[3]);
	}

	/**
	 * Write the header row and every matching user to an open stream.
	 *
	 * @param resource $handle           Stream to write to
	 * @param bool     $include_inactive Whether inactive users are included
	 * @param int      $group_id         Only members of this group (not pending), 0 for all users
	 * @param bool     $with_birthday    Whether the birthday column is included
	 * @return int Number of users written
	 * @throws \RuntimeException When the stream cannot be written to
	 */
	public function write($handle, $include_inactive, $group_id, $with_birthday)
	{
		// Excel needs the byte order mark to read the file as UTF-8; the CSV import skips it
		$this->write_bytes($handle, "\xEF\xBB\xBF");
		$this->write_record($handle, self::columns($with_birthday));

		$user_types = [USER_NORMAL, USER_FOUNDER];

		if ($include_inactive)
		{
			$user_types[] = USER_INACTIVE;
		}

		$count = 0;
		$last_user_id = 0;

		// Page by user_id rather than offset, so every database driver
		// reads each user exactly once however many there are
		do
		{
			$sql_array = [
				'SELECT'	=> 'u.user_id, u.username, u.user_email, u.user_lang, u.user_birthday',
				'FROM'		=> [$this->users_table => 'u'],
				'WHERE'		=> $this->db->sql_in_set('u.user_type', $user_types) . '
					AND u.user_id > ' . (int) $last_user_id,
				'ORDER_BY'	=> 'u.user_id ASC',
			];

			if ($group_id)
			{
				$sql_array['FROM'][$this->user_group_table] = 'ug';
				$sql_array['WHERE'] .= '
					AND ug.user_id = u.user_id
					AND ug.group_id = ' . (int) $group_id . '
					AND ug.user_pending = 0';
			}

			$result = $this->db->sql_query_limit($this->db->sql_build_query('SELECT', $sql_array), self::BATCH_SIZE);
			$rows = $this->db->sql_fetchrowset($result);
			$this->db->sql_freeresult($result);

			foreach ($rows as $row)
			{
				$fields = [$row['username'], $row['user_email'], $row['user_lang']];

				if ($with_birthday)
				{
					$fields[] = self::format_birthday($row['user_birthday']);
				}

				$this->write_record($handle, $fields);
				$last_user_id = (int) $row['user_id'];
				$count++;
			}
		}
		while (count($rows) === self::BATCH_SIZE);

		return $count;
	}

	/**
	 * Write one CSV record, following RFC 4180 like the CSV import reads it:
	 * quotes are escaped by doubling them, never by a backslash.
	 *
	 * @param resource $handle
	 * @param array    $fields
	 * @return void
	 * @throws \RuntimeException
	 */
	protected function write_record($handle, array $fields)
	{
		if (fputcsv($handle, $fields, ',', '"', '', "\r\n") === false)
		{
			throw new \RuntimeException('The export file could not be written.');
		}
	}

	/**
	 * @param resource $handle
	 * @param string   $bytes
	 * @return void
	 * @throws \RuntimeException
	 */
	protected function write_bytes($handle, $bytes)
	{
		if (fwrite($handle, $bytes) !== strlen($bytes))
		{
			throw new \RuntimeException('The export file could not be written.');
		}
	}
}
