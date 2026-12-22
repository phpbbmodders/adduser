<?php
/**
 *
 * Add User extension for the phpBB Forum Software package
 *
 * @copyright (c) 2026, phpBB Modders, https://www.phpbbmodders.com/
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace phpbbmodders\adduser\tests\event;

use phpbbmodders\adduser\event\listener;

/**
 * Tests \phpbbmodders\adduser\event\listener
 */
class listener_test extends \phpbb_test_case
{
	protected function setUp(): void
	{
		parent::setUp();

		global $phpbb_root_path, $phpEx;

		if (!function_exists('phpbb_insert_config_array'))
		{
			include($phpbb_root_path . 'includes/functions_acp.' . $phpEx);
		}
	}

	/**
	 * @param int $user_type Type of the user viewing the ACP
	 * @return listener
	 */
	protected function get_listener($user_type = USER_FOUNDER)
	{
		$user = $this->getMockBuilder('\phpbb\user')->disableOriginalConstructor()->getMock();
		$user->data = ['user_type' => $user_type];

		return new listener($user);
	}

	public function test_subscribes_to_the_board_settings_and_module_events()
	{
		$this->assertSame(['core.acp_board_config_edit_add', 'core.modify_module_row'], array_keys(listener::getSubscribedEvents()));
	}

	/**
	 * Board settings shaped like the start of phpBB's User registration page
	 *
	 * @param string $mode Board settings mode
	 * @return \phpbb\event\data
	 */
	protected function board_settings_event($mode)
	{
		return new \phpbb\event\data([
			'mode'			=> $mode,
			'submit'		=> false,
			'display_vars'	=> [
				'title'	=> 'ACP_REGISTER_SETTINGS',
				'vars'	=> [
					'legend1'					=> 'GENERAL_SETTINGS',
					'new_member_post_limit'		=> ['lang' => 'NEW_MEMBER_POST_LIMIT', 'validate' => 'int:0:255', 'type' => false, 'explain' => true],
					'new_member_group_default'	=> ['lang' => 'NEW_MEMBER_GROUP_DEFAULT', 'validate' => 'bool', 'type' => 'radio:yes_no', 'explain' => true],
					'min_name_chars'			=> ['lang' => 'USERNAME_LENGTH', 'validate' => 'int:1', 'type' => false, 'explain' => true],
				],
			],
		]);
	}

	public function test_adds_the_setting_after_the_newly_registered_default()
	{
		$event = $this->board_settings_event('registration');

		$this->get_listener()->add_admin_copy_setting($event);

		$this->assertSame(
			['legend1', 'new_member_post_limit', 'new_member_group_default', 'adduser_admin_copy', 'min_name_chars'],
			array_keys($event['display_vars']['vars'])
		);
		$this->assertSame('bool', $event['display_vars']['vars']['adduser_admin_copy']['validate']);
	}

	public function test_leaves_other_board_settings_pages_alone()
	{
		$event = $this->board_settings_event('settings');
		$before = $event['display_vars'];

		$this->get_listener()->add_admin_copy_setting($event);

		$this->assertSame($before, $event['display_vars']);
	}

	/**
	 * @param string $basename Module basename
	 * @param string $mode     Module mode
	 * @return \phpbb\event\data
	 */
	protected function module_row_event($basename, $mode)
	{
		return new \phpbb\event\data([
			'module_row'	=> ['name' => $basename, 'mode' => $mode, 'display' => 1],
		]);
	}

	public static function module_row_data()
	{
		$basename = '\\phpbbmodders\\adduser\\acp\\adduser_module';

		return [
			'export page, admin'			=> [$basename, 'export', USER_NORMAL, 0],
			'export files page, admin'		=> [$basename, 'exports', USER_NORMAL, 0],
			'stored without backslash'		=> [ltrim($basename, '\\'), 'exports', USER_NORMAL, 0],
			'export page, founder'			=> [$basename, 'export', USER_FOUNDER, 1],
			'add user page, admin'			=> [$basename, 'main', USER_NORMAL, 1],
			'csv page, admin'				=> [$basename, 'csv', USER_NORMAL, 1],
			'other module, same mode'		=> ['\\other\\ext\\acp\\main_module', 'export', USER_NORMAL, 1],
		];
	}

	/**
	 * @dataProvider module_row_data
	 */
	public function test_export_pages_are_hidden_from_non_founders($basename, $mode, $user_type, $display)
	{
		$event = $this->module_row_event($basename, $mode);

		$this->get_listener($user_type)->hide_founder_modules($event);

		$this->assertSame($display, $event['module_row']['display']);
	}
}
