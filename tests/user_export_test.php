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

use phpbbmodders\adduser\csv_reader;
use phpbbmodders\adduser\user_export;

/**
 * Tests \phpbbmodders\adduser\user_export
 */
class user_export_test extends \phpbb_test_case
{
	/** @var string[] Queries the database stub was given */
	protected $queries = [];

	/**
	 * A database stub that answers each query with the next batch of rows.
	 *
	 * @param array[] $batches Rows returned by each query in turn
	 * @return \phpbb\db\driver\driver_interface
	 */
	protected function get_db(array $batches)
	{
		$db = $this->createMock('\phpbb\db\driver\driver_interface');

		$db->method('sql_in_set')->willReturnCallback(function ($field, $values, $negate = false) {
			return $field . ($negate ? ' NOT IN (' : ' IN (') . implode(', ', $values) . ')';
		});
		$db->method('sql_build_query')->willReturnCallback(function ($type, $array) {
			$from = [];
			foreach ($array['FROM'] as $table => $alias)
			{
				$from[] = $table . ' ' . $alias;
			}
			return 'SELECT ' . $array['SELECT'] . ' FROM ' . implode(', ', $from) . ' WHERE ' . $array['WHERE'] . ' ORDER BY ' . $array['ORDER_BY'];
		});
		$db->method('sql_query_limit')->willReturnCallback(function ($query) {
			$this->queries[] = preg_replace('/\s+/', ' ', $query);
			return count($this->queries);
		});
		$db->method('sql_fetchrowset')->willReturnCallback(function ($result) use ($batches) {
			return $batches[$result - 1] ?? [];
		});

		return $db;
	}

	/**
	 * @param string $username
	 * @param int    $user_id
	 * @param string $birthday
	 * @return array A users table row
	 */
	protected function user_row($username, $user_id, $birthday = '')
	{
		return [
			'user_id'		=> $user_id,
			'username'		=> $username,
			'user_email'	=> strtolower($username) . '@example.com',
			'user_lang'		=> 'en',
			'user_birthday'	=> $birthday,
		];
	}

	/**
	 * Run write() into a memory stream.
	 *
	 * @param user_export $exporter
	 * @param array       $arguments include_inactive, group_id, with_birthday
	 * @return array [CSV text, users written]
	 */
	protected function export(user_export $exporter, ...$arguments)
	{
		$handle = fopen('php://memory', 'w+b');
		$count = $exporter->write($handle, ...$arguments);
		rewind($handle);
		$contents = stream_get_contents($handle);
		fclose($handle);

		return [$contents, $count];
	}

	public static function birthday_data()
	{
		return [
			'padded full date'		=> [' 5- 3-1990', '05-03-1990'],
			'two digit day'			=> ['25-12-2001', '25-12-2001'],
			'no year'				=> [' 5- 3-   0', '05-03-0000'],
			'not set'				=> [' 0- 0-   0', ''],
			'empty'					=> ['', ''],
			'garbage'				=> ['someday', ''],
		];
	}

	/**
	 * @dataProvider birthday_data
	 */
	public function test_format_birthday($stored, $expected)
	{
		$this->assertSame($expected, user_export::format_birthday($stored));
	}

	public function test_writes_header_and_rows_that_the_csv_import_reads_back()
	{
		$exporter = new user_export($this->get_db([[
			$this->user_row('alice', 2, ' 5- 3-1990'),
			$this->user_row('Bob "the, builder"', 5),
			$this->user_row('Zoë', 9, ' 1-12-   0'),
		]]), 'phpbb_users', 'phpbb_user_group');

		[$contents, $count] = $this->export($exporter, false, 0, true);

		$this->assertSame(3, $count);
		$this->assertStringStartsWith("\xEF\xBB\xBFusername,email,lang,birthday\r\n", $contents);

		$parsed = (new csv_reader())->parse($contents, 50);

		$this->assertNull($parsed['error']);
		$this->assertSame(['username', 'email', 'lang', 'birthday'], $parsed['columns']);
		$this->assertSame(['alice', 'Bob "the, builder"', 'Zoë'], array_column(array_column($parsed['rows'], 'values'), 'username'));
		$this->assertSame('05-03-1990', $parsed['rows'][0]['values']['birthday']);
		$this->assertSame('', $parsed['rows'][1]['values']['birthday']);
		$this->assertSame('01-12-0000', $parsed['rows'][2]['values']['birthday']);
		$this->assertSame('zoë@example.com', $parsed['rows'][2]['values']['email']);
	}

	public function test_birthday_column_left_out_when_not_wanted()
	{
		$exporter = new user_export($this->get_db([[$this->user_row('alice', 2, ' 5- 3-1990')]]), 'phpbb_users', 'phpbb_user_group');

		[$contents] = $this->export($exporter, false, 0, false);

		$this->assertSame("\xEF\xBB\xBFusername,email,lang\r\nalice,alice@example.com,en\r\n", $contents);
	}

	public function test_active_users_only_by_default_and_inactive_when_asked()
	{
		$exporter = new user_export($this->get_db([]), 'phpbb_users', 'phpbb_user_group');
		$this->export($exporter, false, 0, false);
		$this->export($exporter, true, 0, false);

		$this->assertStringContainsString('u.user_type IN (' . USER_NORMAL . ', ' . USER_FOUNDER . ') ', $this->queries[0]);
		$this->assertStringContainsString('u.user_type IN (' . USER_NORMAL . ', ' . USER_FOUNDER . ', ' . USER_INACTIVE . ') ', $this->queries[1]);
		$this->assertStringNotContainsString('phpbb_user_group', $this->queries[0]);
	}

	public function test_group_filter_leaves_out_pending_members()
	{
		$exporter = new user_export($this->get_db([]), 'phpbb_users', 'phpbb_user_group');
		$this->export($exporter, false, 7, false);

		$this->assertStringContainsString('FROM phpbb_users u, phpbb_user_group ug', $this->queries[0]);
		$this->assertStringContainsString('AND ug.group_id = 7 AND ug.user_pending = 0', $this->queries[0]);
	}

	public function test_reads_in_batches_by_user_id()
	{
		$first = [];
		for ($i = 1; $i <= user_export::BATCH_SIZE; $i++)
		{
			$first[] = $this->user_row('user' . $i, $i * 2);
		}

		$exporter = new user_export($this->get_db([$first, [$this->user_row('last', 5000)]]), 'phpbb_users', 'phpbb_user_group');

		[, $count] = $this->export($exporter, false, 0, false);

		$this->assertSame(user_export::BATCH_SIZE + 1, $count);
		$this->assertCount(2, $this->queries);
		$this->assertStringContainsString('AND u.user_id > 0 ', $this->queries[0]);
		$this->assertStringContainsString('AND u.user_id > ' . (user_export::BATCH_SIZE * 2) . ' ', $this->queries[1]);
	}
}
