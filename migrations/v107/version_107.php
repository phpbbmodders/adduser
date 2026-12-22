<?php
/**
 *
 * Add User extension for the phpBB Forum Software package
 *
 * @copyright (c) 2026, phpBB Modders, https://www.phpbbmodders.com/
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace phpbbmodders\adduser\migrations\v107;

/**
 * Adds the founder-only Export users to CSV and Export files pages.
 */
class version_107 extends \phpbb\db\migration\migration
{
	public static function depends_on()
	{
		return ['\phpbbmodders\adduser\migrations\v106\version_106'];
	}

	public function update_data()
	{
		return [
			['module.add', [
				'acp',
				'ACP_CAT_USERS',
				[
					'module_basename'	=> '\phpbbmodders\adduser\acp\adduser_module',
					'modes'				=> ['export', 'exports'],
				],
			]],
		];
	}

	public function revert_data()
	{
		return [
			['module.remove', [
				'acp',
				'ACP_CAT_USERS',
				[
					'module_basename'	=> '\phpbbmodders\adduser\acp\adduser_module',
					'modes'				=> ['export', 'exports'],
				],
			]],
		];
	}
}
