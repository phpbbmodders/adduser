<?php
/**
 *
 * Add User extension for the phpBB Forum Software package
 *
 * @copyright (c) 2026, phpBB Modders, https://www.phpbbmodders.com/
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace phpbbmodders\adduser\event;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Add User event listener
 */
class listener implements EventSubscriberInterface
{
	/** @var string[] Module modes only founders may see */
	const FOUNDER_MODES = ['export', 'exports'];

	/** @var \phpbb\user */
	protected $user;

	/**
	 * @param \phpbb\user $user
	 */
	public function __construct(\phpbb\user $user)
	{
		$this->user = $user;
	}

	public static function getSubscribedEvents()
	{
		return [
			'core.acp_board_config_edit_add'	=> 'add_admin_copy_setting',
			'core.modify_module_row'			=> 'hide_founder_modules',
		];
	}

	/**
	 * Hide the Export users to CSV and User export files pages from the menu
	 * of administrators who are not founders. The pages check for a founder
	 * themselves too; this only keeps the menu from offering them.
	 *
	 * @param \phpbb\event\data $event core.modify_module_row data
	 * @return void
	 */
	public function hide_founder_modules($event)
	{
		$module_row = $event['module_row'];

		if (ltrim($module_row['name'], '\\') !== 'phpbbmodders\\adduser\\acp\\adduser_module'
			|| !in_array($module_row['mode'], self::FOUNDER_MODES, true)
			|| $this->user->data['user_type'] == USER_FOUNDER)
		{
			return;
		}

		$module_row['display'] = 0;
		$event['module_row'] = $module_row;
	}

	/**
	 * Add the "Send a copy of Add User welcome emails" setting to ACP >
	 * Board settings > User registration settings, after "Set Newly
	 * registered users group to default". Its language strings are in
	 * info_acp_adduser.php, which phpBB loads on every ACP page.
	 *
	 * @param \phpbb\event\data $event core.acp_board_config_edit_add data
	 * @return void
	 */
	public function add_admin_copy_setting($event)
	{
		if ($event['mode'] !== 'registration')
		{
			return;
		}

		$display_vars = $event['display_vars'];
		$display_vars['vars'] = phpbb_insert_config_array($display_vars['vars'], [
			'adduser_admin_copy'	=> ['lang' => 'ADDUSER_ADMIN_COPY', 'validate' => 'bool', 'type' => 'radio:yes_no', 'explain' => true],
		], ['after' => 'new_member_group_default']);
		$event['display_vars'] = $display_vars;
	}
}
