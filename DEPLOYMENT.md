# Hosting guide

## Local development
Install PHP 8.1+ with the PDO SQLite extension. Run the installer and local web server as shown in README.md.

## cPanel / shared hosting
1. Confirm that PHP 8.1+ and PDO SQLite are available, and that you can open a hosting terminal.
2. Make a separate project directory, for example in your account home outside `public_html`. Extract this edition into it. Do not overwrite an existing website or CRM.
3. Set the intended new subdomain's document root to the project's `public/` folder only. If your host will not allow this, ask the host to configure an equivalent, secure web-root arrangement before deploying.
4. Run `php bin/install.php` from the project directory. If the host uses a version-specific PHP executable, select the appropriate one.
5. Ensure the PHP process can write to the private database file and its parent directory, keeping access limited to the application account. Do not use world-writable permissions.
6. Enable HTTPS and visit the new subdomain. Check that paths such as `/storage/crm.sqlite`, `/src/bootstrap.php`, `/database/schema.sql` and `/bin/install.php` are not accessible.
7. Keep backups in a private, access-controlled location. Never put backups into the GitHub repository.

The community edition is a separate SQLite application. No MySQL production import is supported. Do not point this application at a live MySQL database or transfer personal data into the public repository.

## GitHub publishing (maintainer checklist)
- Confirm that you have the rights to publish the code and name under the MIT license.
- Extract the ZIP. Upload its **contents** (including hidden files such as .gitignore), not the ZIP archive itself. Do not upload your installed storage folder or a production backup.
- Review the file list and commit to your public repository. For a repository with an existing README or license, replace those files only if you agree with the new content.
- Run the test workflow, try the application locally, fix any problems and document releases when ready.

## Updating an existing Community Edition
Keep the SQLite database in its private location and back it up first. Version 0.2.0 uses the same schema as the initial version; no import or migration is required. Replace the community code (not any production website or CRM), test against a private copy, and verify login and CSV behavior before deployment. Never commit the database or downloaded CSVs.
