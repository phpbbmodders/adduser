# Add User update screenshots — 12/21/2026

Screenshots of the new user export in Add User 1.0.7-dev. Both pages are for board founders only; other administrators don't see them. Taken on phpBB 3.3.20 with the standard test fixtures.

## Export users to CSV

The new export page. It saves the board's users as a CSV file with the columns Add users from CSV reads, so the file can add the same users to another board. Inactive users can be included, and the list can be limited to one group. Bots and passwords are never exported.

[<img src="adduser-export.png" width="640" height="450" alt="The Export users to CSV page: the Include inactive users choice, the Group list set to All users, and the Export button." />](adduser-export.png)

## User export files

The new page for the saved exports, kept in store/phpbbmodders_adduser/ until deleted. Each file can be downloaded, and marked files or all of them deleted after a confirmation. Every export, download and deletion is recorded in the admin log.

[<img src="adduser-export-files.png" width="640" height="450" alt="The User export files page: two saved exports, of 1 and 6 users, each with a Download link and a Mark box, and Delete marked and Delete all buttons." />](adduser-export-files.png)
